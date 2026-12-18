-- S3 storage: the files are in the bucket, not on disk; the backend redirects there (see location
-- @s3_redirect). First, so that none of the headers below end up next to the backend's.
if os.getenv("STORAGE_DRIVER") == 's3' then
  return ngx.exec('@s3_redirect')
end

-- authenticated resources: keep shared caches from storing them and serving them on without re-checking the token.
-- The CDN of the Testcenter is the exception: it may keep them for a while, under their URL with the group token.
-- With its version in the URL, a file never changes under it, so the browser may keep it for BROWSER_CACHE_SECONDS
-- without asking again; the CDN still only for CDN_CACHE_SECONDS, since it does not check the token again.
-- Set for every path this handler serves.
local cdn = require 'cdn'
local browser_cache = require 'browser_cache'
local browser_max_age = ngx.ctx.versioned and "max-age=" .. browser_cache.seconds .. ", immutable" or "max-age=0"
if cdn.active then
  ngx.header["Cache-Control"] = "public, " .. browser_max_age .. ", s-maxage=" .. cdn.cache_seconds
elseif ngx.ctx.versioned then
  ngx.header["Cache-Control"] = "private, " .. browser_max_age
else
  ngx.header["Cache-Control"] = "private"
end

local includeFiles = os.getenv("REDIS_CACHE_FILES")

if (includeFiles ~= nil)
  and (includeFiles:lower() ~= 'yes')
  and (includeFiles:lower() ~= 'on')
  and (includeFiles:lower() ~= 'true')
  and (includeFiles ~= '1')
then
  ngx.log(ngx.INFO, 'Cache Server is not configured for files')
  ngx.header["X-Source"] = "Disk"
  ngx.exec(ngx.var.file_path)
  return
end

local files_cache = require 'files_cache'

local filePath = ngx.var.file_path

local fileContent = files_cache.load(filePath)

if fileContent ~= nil then
  ngx.status = ngx.HTTP_OK
  ngx.header["X-Source"] = "Cache"
  ngx.say(fileContent)
  return ngx.exit(ngx.status)
end

ngx.header["X-Source"] = "Disk"
ngx.exec(ngx.var.file_path)
