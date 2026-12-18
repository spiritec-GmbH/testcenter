<?php
declare(strict_types=1);

/**
 * The optional path segment `v{modification time}` in front of `Resource/`, e.g. `v1797596880/Resource/player.html`:
 * the URL of a resource changes whenever the file does, so browsers and CDN never serve an outdated version of it.
 * Whoever delivers the file ignores the segment: the File-Server (file-server/auth/auth.lua) and
 * TestController::getFile.
 */
class ResourceVersion {
  static function addTo(string $path, int $modificationTime): string {
    return "v{$modificationTime}/{$path}";
  }

  static function removeFrom(string $path): string {
    return preg_replace('#^v\d+/#', '', $path);
  }
}
