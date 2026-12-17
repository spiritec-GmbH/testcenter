local cdn = require 'cdn'

-- A cache that kept an error would go on serving it after its cause is gone, e.g. a file is uploaded after all.
if ngx.status >= 400 then
  ngx.header['Cache-Control'] = 'no-store'
end

-- Through the CDN, files come from another origin than the page. Also on errors, so that the page can tell them apart.
if cdn.active then
  ngx.header['Access-Control-Allow-Origin'] = '*'
  ngx.header['Access-Control-Expose-Headers'] = 'Error-ID'
end
