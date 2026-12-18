local cdn = require 'cdn'

-- A cache that kept an error would go on serving it after its cause is gone, e.g. a file is uploaded after all.
if ngx.status >= 400 then
  ngx.header['Cache-Control'] = 'no-store'
end

-- Through the CDN, files come from another origin than the page. Also on errors, so that the page can tell them apart.
-- CORS_ALLOW_ALL is for development: the headless e2e tests load the files from another origin too.
if cdn.active or os.getenv('CORS_ALLOW_ALL') == 'true' then
  ngx.header['Access-Control-Allow-Origin'] = '*'
  ngx.header['Access-Control-Expose-Headers'] = 'Error-ID'
end
