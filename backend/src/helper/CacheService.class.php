<?php
declare(strict_types=1);
/** @noinspection PhpUnhandledExceptionInspection */

class CacheService {
  private static Redis|null $redis = null;

  private static function connect(): bool {
    if (
      !SystemConfig::$cacheServer_host or
      !SystemConfig::$cacheServer_port or
      !SystemConfig::$cacheServer_password
    ) {
      return false;
    }
    if (!isset(self::$redis)) {
      try {
        self::$redis = new Redis([
          'host' => SystemConfig::$cacheServer_host,
          'port' => SystemConfig::$cacheServer_port,
          'auth' => SystemConfig::$cacheServer_password,
          // each PHP process keeps its connection open across requests: a new connection per request would, with
          // hundreds of requests a second, use up the free ports of the container
          'persistent' => true,
          // a request waits for an unreachable or hanging Redis no longer than for the broadcaster, instead of the
          // 60 seconds of default_socket_timeout
          'connectTimeout' => 1,
          'readTimeout' => 1
        ]);
      } catch (RedisException $exception) {
        throw new Exception("Could not reach Cache-Service: " . $exception->getMessage());
      }
    }
    return true;
  }

  public static function storeFile(StoragePath $filePath): void {
    if (!SystemConfig::$cacheServer_includeFiles) {
      return;
    }
    if (!self::connect()) {
      return;
    }
    // the file-server looks files up by their URL path, which starts with a slash
    $key = "file:/$filePath";
    if (self::$redis->exists($key)) {
      self::$redis->expire($key, 24 * 60 * 60);
    } else {
      try {
        self::$redis->set($key, Storage::getDriver()->get($filePath), 24 * 60 * 60);
      } catch (RedisException $e) {
        error_log('Cache exhausted: ' . $filePath);
      }
    }
  }

  static function getStatusFilesCache(): string {
    if (
      !SystemConfig::$cacheServer_host or
      !SystemConfig::$cacheServer_port or
      !SystemConfig::$cacheServer_password or
      !SystemConfig::$cacheServer_includeFiles
    ) {
      return 'off';
    }
    try {
      self::connect();
    } catch (RedisException $exception) {
      return 'unreachable';
    }
    return 'on';
  }

  public static function getFailedLogins(string $name): int {
    if (!self::connect()) return 0;
    $loginsFailed = self::$redis->get("login-failed:$name:");
    return (int) $loginsFailed;
  }

  public static function addFailedLogin(string $name): void {
    if (!self::connect()) return;
    $loginsFailed = self::getFailedLogins($name);
    $loginsFailed++;
    self::$redis->set("login-failed:$name:", $loginsFailed, 30 * 60);
  }

  public static function resetFailedLogins(string $name): void {
    if (!self::connect()) return;

    self::$redis->del("login-failed:$name:");
  }

  /**
   * @return bool false if the message could not be published; Redis then is not configured or not reachable
   */
  public static function publish(string $channel, string $message): bool {
    try {
      if (!self::connect()) {
        return false;
      }
      self::$redis->publish($channel, $message);
      return true;
    } catch (Exception $exception) {
      error_log("Could not publish on `{$channel}`: " . $exception->getMessage());
      return false;
    }
  }

  public static function flush(): void {
    if (!self::connect()) return;
    self::$redis->flushDB();
  }
}
