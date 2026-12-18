import { fakeAsync, TestBed, tick } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { FileServerService } from '@shared/services/file-server.service';
import { FileTokenService } from './file-token.service';

describe('FileTokenService', () => {
  let service: FileTokenService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        { provide: 'BACKEND_URL', useValue: '/api/' },
        { provide: FileServerService, useValue: { getBaseUrl: () => '/fs/' } },
        provideHttpClient(),
        provideHttpClientTesting()
      ]
    });
    service = TestBed.inject(FileTokenService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('puts the token into the address of the files', () => {
    service.start('7', { token: '100.first', renewIn: 60 });

    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/100.first/ws_2');
    service.stop();
  });

  it('gets the next token after renewIn seconds', fakeAsync(() => {
    service.start('7', { token: '100.first', renewIn: 60 });

    tick(59_999);
    httpTesting.expectNone('/api/test/7/file-token');
    tick(1);
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '200.second', renewIn: 120 });
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/200.second/ws_2');

    tick(120_000);
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '300.third', renewIn: 120 });
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/300.third/ws_2');
    // fakeAsync runs the timers left at its end, which would get the next token
    service.stop();
  }));

  it('keeps the token and tries again a minute later if getting the next one fails', fakeAsync(() => {
    service.start('7', { token: '100.first', renewIn: 60 });

    tick(60_000);
    httpTesting.expectOne('/api/test/7/file-token').flush('', { status: 500, statusText: 'Server Error' });
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/100.first/ws_2');

    tick(60_000);
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '200.second', renewIn: 120 });
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/200.second/ws_2');
    service.stop();
  }));

  it('stops getting tokens when the test is left', fakeAsync(() => {
    service.start('7', { token: '100.first', renewIn: 60 });

    service.stop();
    tick(60_000);
    httpTesting.expectNone('/api/test/7/file-token');
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file//ws_2');
  }));
});
