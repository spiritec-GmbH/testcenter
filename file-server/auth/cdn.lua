-- Do browsers load the test files through a CDN? With s3 they get a redirect to the bucket instead, which is of no use
-- to a CDN. frontend/cdn.envsh decides by the same rule which address browsers get.

local url = os.getenv('CDN_URL') or ''

local cdn = {}

cdn.active = url ~= '' and os.getenv('CDN_TEST_FILES') == 'true' and os.getenv('STORAGE_DRIVER') ~= 's3'
cdn.cache_seconds = os.getenv('CDN_CACHE_SECONDS') or '1800'

return cdn
