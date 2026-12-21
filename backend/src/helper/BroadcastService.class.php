<?php
/** @noinspection PhpUnhandledExceptionInspection */
declare(strict_types=1);
// TODO unit-test
// TODO find a way to integrate this in e2e-tests

class BroadcastService {
  static function getStatus(): string {
    if (!SystemConfig::$broadcaster_url) {
      return 'off';
    }

    $ping = BroadcastService::send('', '', 'GET');

    return ($ping === null) ? 'unreachable' : 'on';
  }

  static function registerChannel(string $channelName, array $data): ?string {
    $bsToken = Random::string(24, true);
    $data['token'] = $bsToken;
    $response = BroadcastService::send("$channelName/register", json_encode($data));

    return ($response !== null) ? $bsToken : null;
  }

  /**
   * Session changes travel through Redis pub/sub instead of HTTP: they are by far the most frequent messages, one with
   * nearly every save of a test taker. Publishing takes well under a millisecond, opens no connection and does not
   * wait for the broadcaster, so a slow or failed broadcaster cannot hold the requests of the test takers. A change
   * published while the broadcaster is not subscribed is lost; a group monitor gets the full state of its sessions
   * from the backend whenever it connects.
   */
  const SESSION_CHANGES_CHANNEL = 'broadcaster:session-changes';

  static function sessionChange(SessionChangeMessage $sessionChange): void {
    BroadcastService::publishSessionChanges([$sessionChange]);
  }

  /**
   * @param SessionChangeMessage[] $sessionChanges An empty list is not sent.
   */
  static function sessionChanges(array $sessionChanges): void {
    if ($sessionChanges === []) {
      return;
    }

    BroadcastService::publishSessionChanges($sessionChanges);
  }

  /**
   * @param SessionChangeMessage[] $sessionChanges
   */
  private static function publishSessionChanges(array $sessionChanges): void {
    if (!SystemConfig::$broadcaster_url) {
      return;
    }

    $perfStart = Perf::now();
    $published = CacheService::publish(BroadcastService::SESSION_CHANGES_CHANNEL, json_encode($sessionChanges));
    Perf::broadcast($perfStart);
    if (!$published) {
      error_log('Session changes not sent to the broadcaster: Redis is not configured or not reachable');
    }
  }

  static function send(string $endpoint, string $message = '', string $verb = "POST"): ?string {
    if (!SystemConfig::$broadcaster_url) {
      return null;
    }

    $curl = curl_init();

    $bsUri = SystemConfig::$broadcaster_url . '/' . $endpoint;

    $headers = ["Content-Type: application/json"];
    if (TestEnvironment::$testMode) {
      $headers[] = "Test-Mode: " . TestEnvironment::$testMode;
    }

    curl_setopt_array($curl, [
      CURLOPT_URL => $bsUri,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => "",
      CURLOPT_MAXREDIRS => 10,
      // Short timeouts: the backend calls the broadcaster within user requests (e.g. on every login), so an
      // unreachable or overloaded broadcaster must not hold PHP workers for long.
      CURLOPT_CONNECTTIMEOUT => 1,
      CURLOPT_TIMEOUT => 2,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => $verb,
      CURLOPT_POSTFIELDS => $message,
      CURLOPT_FAILONERROR => false, // allows to read body on error
      CURLOPT_HTTPHEADER => $headers,
    ]);

    $perfStart = Perf::now();
    $curlResponse = curl_exec($curl);
    Perf::broadcast($perfStart);
    $errorCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if (($errorCode === 0) or ($curlResponse === false)) {
      error_log("Broadcaster responds Error on `[$verb] $endpoint`: not available");
      return null;
    }

    if ($errorCode >= 400) {
      error_log("Broadcaster responds Error on `[$verb] $endpoint`: [$errorCode] $curlResponse");
      return null;
    }

    return $curlResponse;
  }

  public static function getUri(): string {
    if (!SystemConfig::$broadcaster_url) {
      return '';
    }
    return SystemConfig::$broadcaster_url;
  }
}
