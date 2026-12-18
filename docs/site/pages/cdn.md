# CDN

A pull CDN can deliver the static files of the Testcenter: the browsers of the test-takers load them from a server of
the CDN, and the CDN fetches each file from the Testcenter only when it does not have it yet. This takes load off the
Testcenter when many test-takers start at the same time. It is off by default and works with any pull CDN.

| Content | Loaded from | Kept by the CDN | Kept by browsers |
|---|---|---|---|
| JavaScript, styles, fonts (with a hash in the file name) | CDN | one year | one year |
| Images and icons in `assets/` | CDN | `CDN_CACHE_SECONDS` | checked on every use |
| Files of the tests: players, units, media (only with `CDN_TEST_FILES=true`) | CDN | `CDN_CACHE_SECONDS` | `BROWSER_CACHE_SECONDS` |
| Images uploaded by the superadmin (only with `CDN_TEST_FILES=true`) | CDN | one year | one year |
| `index.html`, the API, WebSocket, the worker for the login protection | Testcenter | – | – |

The session token (`AuthToken`) is sent only to the API, never to the CDN.

## Setup

1. Create a pull zone (also called distribution or pull CDN) at the provider. Its origin is the address of the
   Testcenter, e.g. `https://testcenter.example.org`.
2. Check the [requirements](#requirements-for-the-cdn) below.
3. Set the address of the CDN in `.env.prod`, without a path, and apply it with `make testcenter-up`
   (`make testcenter-restart` does not read the changed settings):

   ```
   CDN_URL=https://cdn.example.com
   CDN_TEST_FILES=false
   CDN_CACHE_SECONDS=1800
   ```

   With Helm: `config.cdn.url`, `config.cdn.testFiles` and `config.cdn.cacheSeconds`.
4. Open the Testcenter and check in the network tab of the browser's developer tools that the `.js` and `.css` files
   come from the CDN. If they are blocked, the console names the reason.

The CDN needs its own host name. `CDN_URL` must start with `https://` if the Testcenter is reached via HTTPS, because
browsers block the files otherwise. If `CDN_URL` is not a valid address, the frontend container does not start and its
log says why.

## Files of the tests

With `CDN_TEST_FILES=true` browsers load the players, units and media of the tests from the CDN as well. Read the
following before you switch it on:

- The contents of the tests are then stored at the provider of the CDN, for `CDN_CACHE_SECONDS` after they were last
  fetched from the Testcenter.
- The address of each file contains a token that allows to read the files of the workspace (see
  `FILE_TOKEN_KEY` and `FILE_TOKEN_WINDOW_MINUTES` in `.env.prod`). The Testcenter checks it whenever the CDN fetches a
  file, so without a valid token nobody gets a file. Whoever knows the full address can load a file the CDN has already
  stored for up to `CDN_CACHE_SECONDS` after the token has expired. The provider sees these addresses too.
- Everyone who starts a test within the same window of `FILE_TOKEN_WINDOW_MINUTES` gets the same token, whatever their
  group, so the CDN fetches each file once per window. A token stays valid for one to two windows; browsers get the next
  one in time, so a test may run longer than a window.
- The files of the tests are addressed with the time they were last changed, so a replaced file gets a new address and
  the CDN fetches it anew. Tests started after the change get it at once. Players, unit definitions, coding schemes and
  widgets carry the time of their own file. The media a player loads by itself (images, audio, video) carry the time of
  the latest change to any resource of the workspace, since the player builds their addresses itself: after an upload
  to the workspace, browsers and the CDN load them all once more.

It has no effect in two cases, and the files are then loaded as without a CDN:

- with [S3 storage](./storage-s3.md), because browsers load the files from the bucket there;
- with `FILE_SERVER_ENABLED=false`, because the files then come from the API.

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
  without the CDN, set `CDN_URL=` and run `make testcenter-up`.
- Networks that allow only certain addresses, such as those of schools, must allow the address of the CDN too.
- The provider of the CDN sees the IP addresses of the test-takers. Clarify whether your data protection rules permit
  that.
