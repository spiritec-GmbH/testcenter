import { DOCUMENT, inject, InjectionToken } from '@angular/core';

/**
 * Put this in front of every `assets/...` path: the address of the CDN, if the installation uses one. nginx writes it
 * into index.html (see frontend/nginx.conf), so the same build works for every installation.
 */
export const ASSET_BASE_URL = new InjectionToken<string>('ASSET_BASE_URL', {
  providedIn: 'root',
  factory: () => inject(DOCUMENT).querySelector<HTMLMetaElement>('meta[name="asset-base-url"]')?.content ?? ''
});
