# CDN

A pull CDN can deliver the static files of the Testcenter: the browsers of the test-takers load them from a server of
the CDN, and the CDN fetches each file from the Testcenter only when it does not have it yet. This takes load off the
Testcenter when many test-takers start at the same time. It is off by default and works with any pull CDN.

| Content | Loaded from | Kept by the CDN | Kept by browsers |
|---|---|---|---|
| JavaScript, styles, fonts (with a hash in the file name) | CDN | one year | one year |
| Images and icons in `assets/` | CDN | `CDN_CACHE_SECONDS` | checked on every use |
| `index.html`, the API, WebSocket, the worker for the login protection | Testcenter | – | – |

The session token (`AuthToken`) is sent only to the API, never to the CDN.

## Setup

1. Create a pull zone (also called distribution or pull CDN) at the provider. Its origin is the address of the
   Testcenter, e.g. `https://testcenter.example.org`.
2. Check the [requirements](#requirements-for-the-cdn) below.
3. Set the address of the CDN in `.env.prod`, without a path, and restart with `make testcenter-restart`:

   ```
   CDN_URL=https://cdn.example.com
   CDN_CACHE_SECONDS=1800
   ```

   With Helm: `config.cdn.url` and `config.cdn.cacheSeconds`.
4. Open the Testcenter and check in the network tab of the browser's developer tools that the `.js` and `.css` files
   come from the CDN. If they are blocked, the console names the reason.

The CDN needs its own host name. `CDN_URL` must start with `https://` if the Testcenter is reached via HTTPS, because
browsers block the files otherwise. If `CDN_URL` is not a valid address, the frontend container does not start and its
log says why.

## Requirements for the CDN

- It obeys the `Cache-Control` header of the Testcenter, including `s-maxage` and `no-store`, and sets no cache duration
  of its own.
- It sends the host name of the Testcenter in the `Host` header, not its own. Otherwise the Testcenter's reverse proxy
  answers with 404.
- It passes on the response headers, `Access-Control-Allow-Origin` in particular. The Testcenter sets this header
  itself; if the CDN added it too, it would be there twice and browsers would reject the files.
- It fetches each file from the Testcenter once and not once per CDN location, if it offers that ("origin shield").

For KeyCDN these are the following settings of the zone (see
[HTTP caching headers](https://www.keycdn.com/support/http-caching-headers) and
[origin shield](https://www.keycdn.com/support/origin-shield)):

| Setting | Value |
|---|---|
| Expire | `0` |
| Ignore Cache Control | disabled |
| Origin Shield | enabled |
| CORS | disabled |

Remove your own `Cache-Control` rules from the reverse proxy in front of the Testcenter, e.g. Traefik labels with
`customresponseheaders.Cache-Control`. They replace the headers the Testcenter sets per file.

## Consequences

- If the CDN fails, the Testcenter cannot be used; browsers do not fall back to the Testcenter's own server. To work
  without the CDN, set `CDN_URL=` and restart.
- Networks that allow only certain addresses, such as those of schools, must allow the address of the CDN too.
- The provider of the CDN sees the IP addresses of the test-takers. Clarify whether your data protection rules permit
  that.
