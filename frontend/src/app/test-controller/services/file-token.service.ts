import { Inject, Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Subscription, timer } from 'rxjs';
import { switchMap } from 'rxjs/operators';
import { FileServerService } from '@shared/services/file-server.service';
import { FileToken } from '../interfaces/test-controller.interfaces';

// setTimeout, on which timer() relies, fires at once for more than this
const maxDelayMs = 2 ** 31 - 1;
const retryAfterMs = 60 * 1000;

/**
 * Holds the token that authorizes loading the files of the running test as part of their address. It is the same for
 * everyone in the workspace for a while, so browsers and a CDN keep each file once, and expires after some time: after
 * `renewIn` seconds this gets the next one from the backend, while the current one is still valid.
 */
@Injectable({
  providedIn: 'root'
})
export class FileTokenService {
  private token = '';
  private renewal: Subscription | null = null;

  constructor(
    @Inject('BACKEND_URL') private readonly backendUrl: string,
    private readonly http: HttpClient,
    private readonly fileServerService: FileServerService
  ) { }

  start(testId: string, fileToken: FileToken): void {
    this.stop();
    this.use(testId, fileToken);
  }

  stop(): void {
    this.renewal?.unsubscribe();
    this.renewal = null;
    this.token = '';
  }

  /** The address of the files of the workspace, followed by the path of a file, e.g. `/Resource/player.html`. */
  getWorkspaceUrl(workspaceId: number): string {
    return `${this.fileServerService.getBaseUrl()}file/${this.token}/ws_${workspaceId}`;
  }

  private use(testId: string, fileToken: FileToken): void {
    this.token = fileToken.token;
    this.renewAfter(testId, Math.min(fileToken.renewIn * 1000, maxDelayMs));
  }

  private renewAfter(testId: string, delayMs: number): void {
    this.renewal?.unsubscribe();
    this.renewal = timer(delayMs)
      .pipe(switchMap(() => this.http.get<FileToken>(`${this.backendUrl}test/${testId}/file-token`)))
      .subscribe({
        next: fileToken => this.use(testId, fileToken),
        // the current token is valid for a while longer
        error: () => this.renewAfter(testId, retryAfterMs)
      });
  }
}
