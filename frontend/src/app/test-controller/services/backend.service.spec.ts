import { TestBed } from '@angular/core/testing';
import { HTTP_INTERCEPTORS, provideHttpClient, withInterceptorsFromDi } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { of } from 'rxjs';
import { ErrorInterceptor } from '../../error.interceptor';
import { LoadingFile } from '../interfaces/test-controller.interfaces';
import { BackendService } from './backend.service';
import { FileTokenService } from './file-token.service';

describe('BackendService', () => {
  let service: BackendService;
  let httpTesting: HttpTestingController;
  let token: string;
  let fileTokenService: jasmine.SpyObj<FileTokenService>;

  beforeEach(() => {
    token = '100.first';
    fileTokenService = jasmine.createSpyObj<FileTokenService>(
      'FileTokenService', ['getWorkspaceUrl', 'whenFresh', 'renew']
    );
    fileTokenService.getWorkspaceUrl.and.callFake(workspaceId => `/fs/file/${token}/ws_${workspaceId}`);
    fileTokenService.whenFresh.and.returnValue(of(undefined));
    fileTokenService.renew.and.callFake(() => {
      token = '200.second';
      return of(undefined);
    });
    TestBed.configureTestingModule({
      providers: [
        { provide: 'BACKEND_URL', useValue: '/api/' },
        { provide: 'IS_PRODUCTION_MODE', useValue: true },
        { provide: FileTokenService, useValue: fileTokenService },
        { provide: HTTP_INTERCEPTORS, useClass: ErrorInterceptor, multi: true },
        provideHttpClient(withInterceptorsFromDi()),
        provideHttpClientTesting()
      ]
    });
    service = TestBed.inject(BackendService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  describe('getResource', () => {
    it('loads the file with the token that is fresh by then', () => {
      const loaded: LoadingFile[] = [];

      service.getResource(1, 'Resource/player.html').subscribe(file => loaded.push(file));
      httpTesting.expectOne('/fs/file/100.first/ws_1/Resource/player.html').flush('<html></html>');

      expect(fileTokenService.whenFresh).toHaveBeenCalled();
      expect(fileTokenService.renew).not.toHaveBeenCalled();
      expect(loaded).toContain({ content: '<html></html>' });
    });

    it('renews a refused token and loads the file again with the next one', () => {
      const loaded: LoadingFile[] = [];

      service.getResource(1, 'Resource/player.html').subscribe(file => loaded.push(file));
      httpTesting.expectOne('/fs/file/100.first/ws_1/Resource/player.html')
        .flush('', { status: 403, statusText: 'Forbidden' });
      httpTesting.expectOne('/fs/file/200.second/ws_1/Resource/player.html').flush('<html></html>');

      expect(fileTokenService.renew).toHaveBeenCalledTimes(1);
      expect(loaded).toContain({ content: '<html></html>' });
    });

    it('gives up if the next token is refused as well', () => {
      let error: unknown;

      service.getResource(1, 'Resource/player.html').subscribe({
        error: (e: unknown) => {
          error = e;
        }
      });
      httpTesting.expectOne('/fs/file/100.first/ws_1/Resource/player.html')
        .flush('', { status: 403, statusText: 'Forbidden' });
      httpTesting.expectOne('/fs/file/200.second/ws_1/Resource/player.html')
        .flush('', { status: 403, statusText: 'Forbidden' });

      expect(fileTokenService.renew).toHaveBeenCalledTimes(1);
      expect(error).toEqual(jasmine.objectContaining({ code: 403 }));
    });

    it('does not renew the token for other errors', () => {
      let error: unknown;

      service.getResource(1, 'Resource/missing.html').subscribe({
        error: (e: unknown) => {
          error = e;
        }
      });
      httpTesting.expectOne('/fs/file/100.first/ws_1/Resource/missing.html')
        .flush('', { status: 404, statusText: 'Not Found' });

      expect(fileTokenService.renew).not.toHaveBeenCalled();
      expect(error).toEqual(jasmine.objectContaining({ code: 404 }));
    });
  });
});
