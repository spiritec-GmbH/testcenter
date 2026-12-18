import { DOCUMENT } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { ASSET_BASE_URL } from './asset-base-url';

describe('ASSET_BASE_URL', () => {
  const readFrom = (head: string): string => {
    const document = new DOMParser().parseFromString(`<head>${head}</head>`, 'text/html');
    TestBed.configureTestingModule({ providers: [{ provide: DOCUMENT, useValue: document }] });
    return TestBed.inject(ASSET_BASE_URL);
  };

  it('is the address nginx wrote into index.html', () => {
    const url = readFrom('<meta name="asset-base-url" content="https://cdn.example.com/">');
    expect(url).toBe('https://cdn.example.com/');
  });

  it('is empty when index.html names no address', () => {
    expect(readFrom('')).toBe('');
  });
});
