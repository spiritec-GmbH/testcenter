import { fakeAsync, TestBed, tick } from '@angular/core/testing';
import { DOCUMENT } from '@angular/common';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { FileServerService } from '@shared/services/file-server.service';
import { FileTokenService } from './file-token.service';

describe('FileTokenService', () => {
  let service: FileTokenService;
  let httpTesting: HttpTestingController;
  let page: EventTarget & { visibilityState: DocumentVisibilityState };
  let now: number;

  // a standby: the clock goes on, timers do not (outside fakeAsync, which brings its own clock)
  const sleep = (ms: number) => {
    now += ms;
  };
  const wakeUp = () => {
    page.visibilityState = 'visible';
    page.dispatchEvent(new Event('visibilitychange'));
  };

  beforeEach(() => {
    page = Object.assign(new EventTarget(), { visibilityState: 'visible' as const });
    now = 1_000_000;
    spyOn(Date, 'now').and.callFake(() => now);
    TestBed.configureTestingModule({
      providers: [
        { provide: 'BACKEND_URL', useValue: '/api/' },
        { provide: DOCUMENT, useValue: page },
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

  it('renews the token when the page becomes visible after renewIn seconds have passed', () => {
    service.start('7', { token: '100.first', renewIn: 60 });

    sleep(59_999);
    wakeUp();
    httpTesting.expectNone('/api/test/7/file-token');
    sleep(1);
    wakeUp();
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '200.second', renewIn: 120 });
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/200.second/ws_2');
    service.stop();
  });

  it('lets files be addressed at once while the token is not due', () => {
    service.start('7', { token: '100.first', renewIn: 60 });
    let fresh = false;

    service.whenFresh().subscribe(() => {
      fresh = true;
    });

    expect(fresh).toBeTrue();
    httpTesting.expectNone('/api/test/7/file-token');
    service.stop();
  });

  it('renews a due token before files are addressed, with one request for all', () => {
    service.start('7', { token: '100.first', renewIn: 60 });
    sleep(60_000);
    const urls: string[] = [];

    service.whenFresh().subscribe(() => urls.push(service.getWorkspaceUrl(2)));
    service.whenFresh().subscribe(() => urls.push(service.getWorkspaceUrl(3)));
    expect(urls).toEqual([]);
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '200.second', renewIn: 120 });

    expect(urls).toEqual(['/fs/file/200.second/ws_2', '/fs/file/200.second/ws_3']);
    service.stop();
  });

  it('goes on with the current token if renewing it fails', fakeAsync(() => {
    service.start('7', { token: '100.first', renewIn: 60 });
    let renewed = false;

    service.renew().subscribe(() => {
      renewed = true;
    });
    httpTesting.expectOne('/api/test/7/file-token').flush('', { status: 500, statusText: 'Server Error' });

    expect(renewed).toBeTrue();
    expect(service.getWorkspaceUrl(2)).toBe('/fs/file/100.first/ws_2');
    tick(60_000);
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '200.second', renewIn: 120 });
    service.stop();
  }));

  it('lets those waiting for a renewal go on when the test is left', () => {
    service.start('7', { token: '100.first', renewIn: 60 });
    let renewed = false;

    service.renew().subscribe(() => {
      renewed = true;
    });
    const request = httpTesting.expectOne('/api/test/7/file-token');
    service.stop();

    expect(renewed).toBeTrue();
    expect(request.cancelled).toBeTrue();
    wakeUp();
    httpTesting.expectNone('/api/test/7/file-token');
  });

  it('tells when the token has been replaced by a different one', () => {
    let renewals = 0;
    service.renewed$.subscribe(() => {
      renewals += 1;
    });
    service.start('7', { token: '100.first', renewIn: 60 });

    service.renew();
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '100.first', renewIn: 60 });
    expect(renewals).toBe(0);

    service.renew();
    httpTesting.expectOne('/api/test/7/file-token').flush({ token: '200.second', renewIn: 120 });
    expect(renewals).toBe(1);
    service.stop();
  });
});
