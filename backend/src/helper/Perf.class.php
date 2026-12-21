<?php
declare(strict_types=1);

/**
 * TEMPORARY - measurement for load tests only, never merge.
 *
 * Writes one line per request to /tmp/perf.log:
 *   ts pid method path status wall=ms cpu=ms mem=KiB db=count/ms bc=count/ms <phase>=wallMs/cpuMs ...
 * Phases are intervals between consecutive marks; `rest` is everything after the last mark up to the shutdown.
 */
class Perf {
  private static float $t0;
  private static float $tLast;
  private static float $cpu0;
  private static float $cpuLast;
  private static array $phases = [];
  private static int $dbCount = 0;
  private static float $dbMs = 0;
  private static int $bcCount = 0;
  private static float $bcMs = 0;

  static function start(): void {
    self::$t0 = self::$tLast = hrtime(true) / 1e6;
    self::$cpu0 = self::$cpuLast = self::cpu();
    register_shutdown_function([self::class, 'write']);
  }

  static function mark(string $phase): void {
    if (!isset(self::$t0)) {
      return;
    }
    $t = hrtime(true) / 1e6;
    $cpu = self::cpu();
    self::$phases[] = [$phase, $t - self::$tLast, $cpu - self::$cpuLast];
    self::$tLast = $t;
    self::$cpuLast = $cpu;
  }

  static function db(float $startMs): void {
    self::$dbCount++;
    self::$dbMs += hrtime(true) / 1e6 - $startMs;
  }

  static function broadcast(float $startMs): void {
    self::$bcCount++;
    self::$bcMs += hrtime(true) / 1e6 - $startMs;
  }

  static function now(): float {
    return hrtime(true) / 1e6;
  }

  static function write(): void {
    self::mark('rest');
    $path = strtok($_SERVER['REQUEST_URI'] ?? '-', '?');
    $line = sprintf(
      '%s %d %s %s %d wall=%.2f cpu=%.2f mem=%d db=%d/%.2f bc=%d/%.2f',
      date('H:i:s'),
      getmypid(),
      $_SERVER['REQUEST_METHOD'] ?? '-',
      $path,
      http_response_code() ?: 0,
      self::$tLast - self::$t0,
      self::$cpuLast - self::$cpu0,
      intdiv(memory_get_peak_usage(), 1024),
      self::$dbCount,
      self::$dbMs,
      self::$bcCount,
      self::$bcMs
    );
    foreach (self::$phases as [$phase, $wall, $cpu]) {
      $line .= sprintf(' %s=%.2f/%.2f', $phase, $wall, $cpu);
    }
    @file_put_contents('/tmp/perf.log', $line . "\n", FILE_APPEND | LOCK_EX);
  }

  private static function cpu(): float {
    $usage = getrusage();
    return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1000
      + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1000;
  }
}
