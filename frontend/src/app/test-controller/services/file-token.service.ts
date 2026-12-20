import { Inject, Injectable } from '@angular/core';
import { DOCUMENT } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import {
  AsyncSubject, defer, fromEvent, Observable, of, Subject, Subscription, timer
} from 'rxjs';
import { filter } from 'rxjs/operators';
import { FileServerService } from '@shared/services/file-server.service';
import { FileToken } from '../interfaces/test-controller.interfaces';

// setTimeout, on which timer() relies, fires at once for more than this
const maxDelayMs = 2 ** 31 - 1;
const retryAfterMs = 60 * 1000;

/**
 * Holds the token that authorizes loading the files of the running test as part of their address. It is the same for
 * everyone in the workspace for a while, so browsers and a CDN keep each file once, and expires after some time: after
 * `renewIn` seconds this gets the next one from the backend, while the current one is still valid.
 *
 * A timer does not run while the device sleeps, so after a standby the token may have expired before the timer
 * renews it. Therefore the renewal is also due once `renewIn` seconds have passed on the clock of the device, which is
 * checked when the page becomes visible again and by `whenFresh()` before a file is addressed. Only the difference of
 * two readings of that clock counts, so it does not matter if the clock is set wrong.
 *
 * Addresses built before a renewal keep the previous token; `renewed$` tells when to build them again.
 */
@Injectable({
  providedIn: 'root'
})
export class FileTokenService {
  private testId = '';
  private token = '';
  private receivedAt = 0;
  private renewInMs = 0;
  private scheduledRenewal: Subscription | null = null;
  private wakeUp: Subscription | null = null;
  private request: Subscription | null = null;
  private pendingRenewal: AsyncSubject<void> | null = null;
  private readonly renewedSubject = new Subject<void>();

  /** Emits when the token has been replaced by a different one. */
  readonly renewed$ = this.renewedSubject.asObservable();

  constructor(
    @Inject('BACKEND_URL') private readonly backendUrl: string,
    @Inject(DOCUMENT) private readonly document: Document,
    private readonly http: HttpClient,
    private readonly fileServerService: FileServerService
  ) { }

  start(testId: string, fileToken: FileToken): void {
    this.stop();
    this.testId = testId;
    this.use(fileToken);
    this.wakeUp = fromEvent(this.document, 'visibilitychange')
      .pipe(filter(() => this.document.visibilityState === 'visible'))
      .subscribe(() => {
        if (this.isDue()) this.renew();
      });
  }

  stop(): void {
    this.scheduledRenewal?.unsubscribe();
    this.scheduledRenewal = null;
    this.wakeUp?.unsubscribe();
    this.wakeUp = null;
    // lets everyone waiting for a renewal go on
    this.request?.unsubscribe();
    this.request = null;
    this.testId = '';
    this.token = '';
  }

  /** The address of the files of the workspace, followed by the path of a file, e.g. `/Resource/player.html`. */
  getWorkspaceUrl(workspaceId: number): string {
    return `${this.fileServerService.getBaseUrl()}file/${this.token}/ws_${workspaceId}`;
  }

  /** Emits once the token is not due for renewal: at once if it is not, else when the renewal is done. */
  whenFresh(): Observable<void> {
    return defer(() => (this.isDue() ? this.renew() : of(undefined)));
  }

  /**
   * Gets the next token, e.g. because a file was refused with the current one, and emits once that is done. If that
   * fails, the current token is kept and the next attempt is scheduled. Renewals asked for at the same time share
   * one request.
   */
  renew(): Observable<void> {
    if (!this.testId) return of(undefined);
    if (this.pendingRenewal) return this.pendingRenewal.asObservable();
    const renewal = new AsyncSubject<void>();
    this.pendingRenewal = renewal;
    this.request = this.http.get<FileToken>(`${this.backendUrl}test/${this.testId}/file-token`)
      .subscribe({
        next: fileToken => {
          const replaced = fileToken.token !== this.token;
          this.use(fileToken);
          if (replaced) this.renewedSubject.next();
        },
        // the current token may be valid for a while longer
        error: () => this.scheduleRenewal(retryAfterMs)
      });
    // runs when the request is done or stopped
    this.request.add(() => {
      if (this.pendingRenewal === renewal) this.pendingRenewal = null;
      renewal.next();
      renewal.complete();
    });
    return renewal.asObservable();
  }

  private use(fileToken: FileToken): void {
    this.token = fileToken.token;
    this.receivedAt = Date.now();
    this.renewInMs = fileToken.renewIn * 1000;
    this.scheduleRenewal(this.renewInMs);
  }

  private isDue(): boolean {
    return !!this.token && Date.now() - this.receivedAt >= this.renewInMs;
  }

  private scheduleRenewal(delayMs: number): void {
    this.scheduledRenewal?.unsubscribe();
    this.scheduledRenewal = timer(Math.min(delayMs, maxDelayMs)).subscribe(() => this.renew());
  }
}
