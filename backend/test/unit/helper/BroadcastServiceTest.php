<?php
declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class BroadcastServiceTest extends TestCase {
  use MockeryPHPUnitIntegration;

  function setUp(): void {
    SystemConfig::$broadcaster_url = 'http://broadcaster:3000';
  }

  function test_sessionChange_publishesTheChangeAsList(): void {
    $change = SessionChangeMessage::unitState('group', 1, 2, 'unit', ['PRESENTATION_PROGRESS' => 'some']);
    $cacheService = Mockery::mock('alias:' . CacheService::class);
    $cacheService
      ->expects('publish')
      ->with('broadcaster:session-changes', json_encode([$change]))
      ->once()
      ->andReturn(true);

    BroadcastService::sessionChange($change);
  }

  function test_sessionChanges_publishesAllChangesInOneMessage(): void {
    $changes = [
      SessionChangeMessage::testState('group', 1, 2, ['CONTROLLER' => 'RUNNING']),
      SessionChangeMessage::testState('group', 3, 4, ['CONTROLLER' => 'PAUSED'])
    ];
    $cacheService = Mockery::mock('alias:' . CacheService::class);
    $cacheService
      ->expects('publish')
      ->with('broadcaster:session-changes', json_encode($changes))
      ->once()
      ->andReturn(true);

    BroadcastService::sessionChanges($changes);
  }

  function test_sessionChanges_publishesNothingForNoChanges(): void {
    $cacheService = Mockery::mock('alias:' . CacheService::class);
    $cacheService->expects('publish')->never();

    BroadcastService::sessionChanges([]);
  }

  function test_sessionChange_publishesNothingWithoutBroadcaster(): void {
    SystemConfig::$broadcaster_url = '';
    $cacheService = Mockery::mock('alias:' . CacheService::class);
    $cacheService->expects('publish')->never();

    BroadcastService::sessionChange(SessionChangeMessage::testState('group', 1, 2, ['CONTROLLER' => 'RUNNING']));
  }
}
