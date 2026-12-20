import { Inject, Injectable } from '@angular/core';
import {
  HttpClient, HttpContext, HttpEvent, HttpEventType
} from '@angular/common/http';
import {
  defer, Observable, Subscription, throwError
} from 'rxjs';
import {
  catchError, filter, map, switchMap
} from 'rxjs/operators';
import {
  UnitsData, TestData, StateReportEntry, LoadingFile,
  KeyValuePairString, UnitStateUpdate, TestStateUpdate, Review, UnitReview, BookletReview
} from '../interfaces/test-controller.interfaces';
import { SKIP_AUTH_TOKEN } from '../../auth.interceptor';
import { AppError } from '../../app.interfaces';
import { FileTokenService } from './file-token.service';

@Injectable({
  providedIn: 'root'
})
export class BackendService {
  constructor(
    @Inject('BACKEND_URL') public backendUrl: string,
    private http: HttpClient,
    private fileTokenService: FileTokenService
  ) { }

  getReviews(testId: string, unitAlias: string | null): Observable<BookletReview[] | UnitReview[]> {
    return this.http.get<BookletReview[] | UnitReview[]>(
      `${this.backendUrl}test/${testId}${unitAlias ? `/unit/${unitAlias}` : ''}/reviews`);
  }

  deleteReview(testId: string, unitAlias: string | null, reviewID: number): Observable<void> {
    return this.http.delete<void>(
      `${this.backendUrl}test/${testId}${unitAlias ? `/unit/${unitAlias}` : ''}/review/${reviewID}`);
  }

  saveReview(
    testId: string,
    unitAlias: string | null,
    page: number | null,
    pagelabel: string | null,
    priority: number,
    categories: string,
    entry: string,
    reviewer: string | null,
    userAgent: string,
    originalUnitId: string
  ): Observable<void> {
    return this.http.put<void>(
      `${this.backendUrl}test/${testId}${unitAlias ? `/unit/${unitAlias}` : ''}/review`,
      {
        priority, categories, entry, reviewer, page, pagelabel, userAgent, originalUnitId
      }
    );
  }

  updateReview(testId: string, unitAlias: string | null, reviewID: number, priority: number,
               categories: string, entry: string, reviewer: string | null, pagelabel: string | null): Observable<void> {
    return this.http.patch<void>(
      `${this.backendUrl}test/${testId}${unitAlias ? `/unit/${unitAlias}` : ''}/review/${reviewID}`,
      {
        priority, categories, entry, reviewer, pagelabel
      }
    );
  }

  getTestData(testId: string): Observable<TestData> {
    return this.http.get<TestData>(`${this.backendUrl}test/${testId}`);
  }

  getUnitsData(testId: string): Observable<UnitsData> {
    return this.http.get<UnitsData>(`${this.backendUrl}test/${testId}/units`);
  }

  patchTestState(patch: TestStateUpdate): Observable<string> {
    return this.http.patch<string>(`${this.backendUrl}test/${patch.testId}/state`, patch.state);
  }

  addTestLog(testId: string, logEntries: StateReportEntry<string>[]): Subscription {
    return this.http.put(`${this.backendUrl}test/${testId}/log`, logEntries).subscribe();
  }

  patchUnitState(stateUpdate: UnitStateUpdate, originalUnitId: string): Observable<void> {
    return this.http.patch<void>(
      `${this.backendUrl}test/${stateUpdate.testId}/unit/${stateUpdate.unitAlias}/state`,
      { newState: stateUpdate.state, originalUnitId }
    );
  }

  addUnitLog(
    testId: string,
    unitName: string,
    originalUnitId: string,
    logEntries: StateReportEntry<string>[]
  ): Subscription {
    return this.http.put<void>(`${this.backendUrl}test/${testId}/unit/${unitName}/log`, {
      logEntries,
      originalUnitId
    }).subscribe();
  }

  notifyDyingTest(testId: string): void {
    if (navigator.sendBeacon) {
      navigator.sendBeacon(`${this.backendUrl}test/${testId}/connection-lost`);
    } else {
      fetch(`${this.backendUrl}test/${testId}/connection-lost`, {
        keepalive: true,
        method: 'POST'
      });
    }
  }

  updateDataParts(
    testId: string,
    unitAlias: string,
    originalUnitId: string,
    dataParts: KeyValuePairString,
    responseType: string
  ): Observable<void> {
    const timeStamp = Date.now();
    return this.http.put<void>(`${this.backendUrl}test/${testId}/unit/${unitAlias}/response`, {
      timeStamp, dataParts, originalUnitId, responseType
    });
  }

  lockTest(testId: string, timeStamp: number, message: string): Observable<boolean> {
    return this.http
      .patch<boolean>(`${this.backendUrl}test/${testId}/lock`, { timeStamp, message });
  }

  getResource(workspaceId: number, path: string): Observable<LoadingFile> {
    // the address is read on each attempt, so a retry uses the renewed token
    const request = defer(() => this.http
      .get(
        `${this.fileTokenService.getWorkspaceUrl(workspaceId)}/${path}`,
        {
          // the file token in the URL authorizes the request; the header would follow a redirect to another
          // origin and make the browser ask that origin for permission to send it (CORS preflight)
          context: new HttpContext().set(SKIP_AUTH_TOKEN, true),
          responseType: 'text',
          reportProgress: true,
          observe: 'events'
        }
      ));
    return this.fileTokenService.whenFresh()
      .pipe(
        switchMap(() => request),
        // the token expired anyway, e.g. because the clock of the device was changed
        catchError((error: unknown) => ((error instanceof AppError && error.code === 403) ?
          this.fileTokenService.renew().pipe(switchMap(() => request)) :
          throwError(() => error))),
        map((event: HttpEvent<any>) => {
          switch (event.type) {
            case HttpEventType.ResponseHeader:
              return { progress: 0 };

            case HttpEventType.DownloadProgress:
              if (!event.total) { // happens if file is huge because browser switches to chunked loading
                return <LoadingFile>{ progress: 'UNKNOWN' };
              }
              return { progress: Math.round(100 * (event.loaded / event.total)) };

            case HttpEventType.Response:
              if (!event.body.length) {
                // this might happen when file is so large, that memory size get exhausted
                throw new Error(`Empty response for  '${path}'. Most likely the browsers memory was exhausted.`);
              }
              return { content: event.body };

            default:
              return null;
          }
        }),
        filter((progressOfContent): progressOfContent is LoadingFile => progressOfContent != null)
      );
  }
}
