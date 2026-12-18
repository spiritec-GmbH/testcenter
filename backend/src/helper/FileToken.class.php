<?php
declare(strict_types=1);

/**
 * The token in the address of the files of a test: `{expiry}.{signature}`, signed with FILE_TOKEN_KEY over the
 * workspace and the expiry. It allows to read the resources of that workspace until the expiry.
 *
 * Everyone who gets one within the same window of FILE_TOKEN_WINDOW_MINUTES gets the same one, whatever their group,
 * so browsers and a CDN keep each file once. A token expires at the end of the window after the one it was issued in,
 * so it stays valid for at least one window; clients get a new one in that time (see renewIn).
 *
 * The File-Server checks it the same way: file-server/auth/file_token.lua. The time is the real one, not the test
 * clock of TestEnvironment, as the File-Server knows only that.
 */
class FileToken {
  /** @return array{token: string, renewIn: int} renewIn: seconds after which to ask for the next one */
  static function issue(int $workspaceId, int $now): array {
    $window = SystemConfig::$fileToken_windowMinutes * 60;
    $windowEnd = (intdiv($now, $window) + 1) * $window;
    $expiry = $windowEnd + $window;
    return [
      'token' => $expiry . '.' . self::sign($workspaceId, $expiry),
      // the next token is issued from the end of this window on; spread over half a window, so that not every
      // client asks at the same moment, while the current one still has at least half a window left
      'renewIn' => $windowEnd - $now + random_int(0, intdiv($window, 2))
    ];
  }

  static function isValid(string $token, int $workspaceId, int $now): bool {
    if (!preg_match('/^(\d+)\.([A-Za-z0-9_-]+)$/', $token, $parts)) {
      return false;
    }
    $expiry = (int) $parts[1];
    return $expiry > $now and hash_equals(self::sign($workspaceId, $expiry), $parts[2]);
  }

  private static function sign(int $workspaceId, int $expiry): string {
    $hmac = hash_hmac('sha1', "{$workspaceId}:{$expiry}", SystemConfig::$fileToken_key, true);
    return rtrim(strtr(base64_encode($hmac), '+/', '-_'), '=');
  }
}
