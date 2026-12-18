-- How long browsers keep a test file whose URL names its version (see auth.lua), in seconds. Loaded at startup
-- (init_by_lua in nginx.conf), so that an invalid value stops nginx instead of reaching the browsers.

local seconds = os.getenv('BROWSER_CACHE_SECONDS') or ''
if seconds == '' then
  seconds = '86400'
end
if not seconds:match('^%d+$') then
  error('BROWSER_CACHE_SECONDS must be a number, but is: ' .. seconds)
end

return { seconds = seconds }
