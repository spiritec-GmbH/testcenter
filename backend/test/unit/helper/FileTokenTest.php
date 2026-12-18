<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class FileTokenTest extends TestCase {
  // windowMinutes is 60 in bootstrap.php; 1797595200 is the start of a window
  const int WINDOW_START = 1797595200;

  function test_issue_sameTokenWithinAWindow(): void {
    $first = FileToken::issue(1, self::WINDOW_START);
    $last = FileToken::issue(1, self::WINDOW_START + 3599);

    static::assertSame($first['token'], $last['token']);
    static::assertStringStartsWith((self::WINDOW_START + 7200) . '.', $first['token']);
  }

  function test_issue_newTokenInTheNextWindow(): void {
    $token = FileToken::issue(1, self::WINDOW_START)['token'];
    $next = FileToken::issue(1, self::WINDOW_START + 3600)['token'];

    static::assertNotSame($token, $next);
    static::assertStringStartsWith((self::WINDOW_START + 10800) . '.', $next);
  }

  function test_issue_renewInWithinTheFirstHalfOfTheNextWindow(): void {
    $renewIn = FileToken::issue(1, self::WINDOW_START + 600)['renewIn'];

    static::assertGreaterThanOrEqual(3000, $renewIn);
    static::assertLessThanOrEqual(3000 + 1800, $renewIn);
  }

  function test_isValid(): void {
    $token = FileToken::issue(1, self::WINDOW_START)['token'];

    static::assertTrue(FileToken::isValid($token, 1, self::WINDOW_START + 7199));
    static::assertFalse(FileToken::isValid($token, 1, self::WINDOW_START + 7200), 'expired');
    static::assertFalse(FileToken::isValid($token, 2, self::WINDOW_START), 'other workspace');
    static::assertFalse(FileToken::isValid('9999999999.' . explode('.', $token)[1], 1, self::WINDOW_START), 'other expiry');
    static::assertFalse(FileToken::isValid('static:group:sample_group', 1, self::WINDOW_START), 'not a token');
  }

  function test_isValid_onlyWithTheKey(): void {
    $token = FileToken::issue(1, self::WINDOW_START)['token'];
    SystemConfig::$fileToken_key = 'another-file-token-key';

    static::assertFalse(FileToken::isValid($token, 1, self::WINDOW_START));
  }
}
