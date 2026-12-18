import { Inject, Injectable } from '@angular/core';
import {
  HttpInterceptor, HttpRequest,
  HttpHandler, HttpEvent, HttpContextToken
} from '@angular/common/http';
import { Observable } from 'rxjs';
import { MainDataService } from './shared/shared.module';

/** Set on requests to the backend that must go without the AuthToken header. */
export const SKIP_AUTH_TOKEN = new HttpContextToken<boolean>(() => false);

/** Sends the AuthToken to the backend, and only there: no other server (e.g. a CDN) may get to know it. */
@Injectable()
export class AuthInterceptor implements HttpInterceptor {
  constructor(@Inject('BACKEND_URL') private backendUrl: string,
              private mainDataService: MainDataService) { }

  intercept(request: HttpRequest<unknown>, next: HttpHandler): Observable<HttpEvent<unknown>> {
    if (!request.url.startsWith(this.backendUrl) || request.context.get(SKIP_AUTH_TOKEN)) {
      return next.handle(request);
    }

    let tokenStr = '';
    const authData = this.mainDataService.getAuthData();
    if (authData && authData.token) {
      tokenStr = authData.token;
    }
    const requestA = request.clone({
      setHeaders: {
        AuthToken: tokenStr
      }
    });
    return next.handle(requestA);
  }
}
