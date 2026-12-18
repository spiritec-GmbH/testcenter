-- Checks the token in the address of a file: `{expiry}.{signature}`, signed with FILE_TOKEN_KEY over the workspace and
-- the expiry. The backend issues it and checks it the same way: backend/src/helper/FileToken.class.php.
-- Loaded at startup (init_by_lua in nginx.conf), so that a missing key stops nginx instead of rejecting every file.

local key = os.getenv('FILE_TOKEN_KEY') or ''
if #key < 16 then
  error('FILE_TOKEN_KEY must be a random value of at least 16 characters, e.g. `openssl rand -hex 32`.')
end

local function sign(workspace_id, expiry)
  local signature = ngx.encode_base64(ngx.hmac_sha1(key, workspace_id .. ':' .. expiry), true)
  return (signature:gsub('+', '-'):gsub('/', '_'))
end

-- compares in constant time, so the time taken tells nothing about how much of a guessed signature is right
local function equals(a, b)
  if #a ~= #b then
    return false
  end
  local difference = 0
  for i = 1, #a do
    difference = bit.bor(difference, bit.bxor(a:byte(i), b:byte(i)))
  end
  return difference == 0
end

local file_token = {}

function file_token.is_valid(token, workspace_id)
  local expiry, signature = string.match(token, '^(%d+)%.([A-Za-z0-9_-]+)$')
  if not expiry or tonumber(expiry) <= ngx.time() then
    return false
  end
  return equals(sign(workspace_id, expiry), signature)
end

return file_token
