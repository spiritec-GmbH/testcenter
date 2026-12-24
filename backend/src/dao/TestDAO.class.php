<?php

/** @noinspection PhpUnhandledExceptionInspection */
declare(strict_types=1);

class TestDAO extends DAO {
  // TODO unit test
  public function getTestByPerson(int $personId, string $testName): TestData | null {
    $test = $this->_(
      'select tests.locked, tests.name, tests.id, tests.file_id, tests.laststate, tests.label, tests.running from tests
            where tests.person_id=:personId and tests.name=:testname',
      [
        ':personId' => $personId,
        ':testname' => $testName
      ]
    );

    if (!$test) {
      return null;
    }
    return new TestData(
      $test['id'],
      $test['name'],
      $test['file_id'],
      $test['label'],
      '',
      (bool) $test['locked'],
      (bool) $test['running'],
      JSON::decode($test['laststate'])
    );
  }

  // Concurrent requests for the same person and booklet can all try to create the test. The unique constraint on
  // (person_id, name) lets only the first insert through; every request then reads that one test.
  public function getOrCreateTest(int $personId, TestName $testName, string $bookletLabel): TestData {
    $this->_(
      'insert into tests (person_id, name, label, laststate, file_id) values (:person_id, :name, :label, :state, :file_id)
        on conflict (person_id, name) do nothing',
      [
        ':person_id' => $personId,
        ':name' => $testName->name,
        ':label' => $bookletLabel,
        ':state' => json_encode((object) []),
        ':file_id' => $testName->bookletFileId
      ]
    );

    return $this->getTestByPerson($personId, $testName->name)
      ?? throw new Exception("Test `$testName->name` of person #$personId could neither be found nor created.");
  }

  // TODO unit test
  public function getTestById(int $testId): TestData|null {
    $test = $this->_(
      'select tests.locked, tests.name, tests.id, tests.file_id, tests.laststate, tests.label, tests.running from tests where id = :id',
      [
        ':id' => $testId
      ]
    );

    if (!$test) {
      return null;
    }

    return new TestData(
      $test['id'],
      $test['name'],
      $test['file_id'],
      $test['label'],
      '',
      (bool) $test['locked'],
      (bool) $test['running'],
      JSON::decode($test['laststate'])
    );
  }

  // TODO unit test
  public function addTestReview(
    int $testId,
    int $priority,
    string $categories,
    string $entry,
    string $userAgent,
    int $personId,
    ?string $reviewer = null
  ): void {
    $this->_(
      'insert into test_reviews (booklet_id, person_id, reviewtime, priority, categories, entry, reviewer, user_agent) values(:b, :person, :t, :p, :c, :e, :s, :u)',
      [
        ':b' => $testId,
        ':person' => $personId,
        ':t' => TimeStamp::toSQLFormat(TimeStamp::now()),
        ':p' => $priority,
        ':c' => $categories,
        ':e' => $entry,
        ':s' => $reviewer,
        ':u' => $userAgent
      ]
    );
  }

  // TODO unit test
  public function addUnitReview(
    int $testId,
    string $unitName,
    int $priority,
    string $categories,
    string $entry,
    string $userAgent,
    string $originalUnitId,
    int $personId,
    ?int $page = null,
    ?string $pageLabel = null,
    ?string $reviewer = null,
  ): void {
    $this->_(
      'insert into units (name, test_id, original_unit_id) values(:u, :t, :o) on conflict do nothing',
      [
        ':u' => $unitName,
        ':t' => $testId,
        ':o' => $originalUnitId
      ]
    );
    $this->_(
      'insert into unit_reviews (
            unit_name,
            person_id,
            test_id,
            reviewtime,
            priority,
            categories,
            entry,
            reviewer,
            page,
            pagelabel,
            user_agent
        ) values (:unit_name, :person_id, :test_id, :t, :p, :c, :e, :s, :pa, :pl, :ua)
          ',
      [
        ':unit_name' => $unitName,
        ':person_id' => $personId,
        ':test_id' => $testId,
        ':t' => TimeStamp::toSQLFormat(TimeStamp::now()),
        ':p' => $priority,
        ':c' => $categories,
        ':e' => $entry,
        ':s' => $reviewer,
        ':pa' => $page,
        ':pl' => $pageLabel,
        ':ua' => $userAgent,
      ]
    );
  }

  public function getUnitReviews(int $testId, string $unitName, int $personId): array {
    return $this->_(
      'select
            unit_reviews.id,
            unit_reviews.unit_name,
            unit_reviews.test_id,
            unit_reviews.person_id,
            unit_reviews.reviewtime,
            unit_reviews.priority,
            unit_reviews.categories,
            unit_reviews.entry,
            unit_reviews.reviewer,
            unit_reviews.page,
            unit_reviews.pagelabel,
            unit_reviews.user_agent as "userAgent",
            units.original_unit_id as "originalUnitId"
          from unit_reviews
          left join units on units.test_id = unit_reviews.test_id
              and units.name = unit_reviews.unit_name
          where unit_reviews.test_id = :test_id
            and unit_reviews.unit_name = :unit_name
            and unit_reviews.person_id = :person_id
          order by unit_reviews.reviewtime desc',
      [
        ':test_id' => $testId,
        ':unit_name' => $unitName,
        ':person_id' => $personId
      ],
      true
    );
  }

  public function getTestReviews(int $testId, int $personId): array {
    return $this->_(
        'select
          id,
          booklet_id,
          person_id,
          reviewtime,
          priority,
          categories,
          entry,
          reviewer,
          user_agent as "userAgent"
        from test_reviews
        where booklet_id = :test_id
          and person_id = :person_id
        order by reviewtime desc',
        [
          ':test_id' => $testId,
          ':person_id' => $personId
        ],
        true
      );
  }

  public function deleteUnitReview(int $reviewId, int $personId): void {
    $this->_(
      'delete from unit_reviews 
        where id = :id 
            and person_id = :person_id',
      [
        ':id' => $reviewId,
        ':person_id' => $personId
      ]
    );
  }
    public function deleteTestReview(int $reviewId, int $personId): void {
      $this->_(
        'delete from test_reviews 
        where id = :id 
          and person_id = :person_id',
        [
          ':id' => $reviewId,
          ':person_id' => $personId
        ]
      );
  }

  public function updateUnitReview(
    int $reviewId,
    int $priority,
    string $categories,
    string $entry,
    ?string $reviewer,
    int $personId,
    ?string $pagelabel
  ): void {
    $this->_(
      'update unit_reviews
      set
        priority = :p,
        categories = :c,
        entry = :e,
        reviewer = :s,
        person_id = :person_id,
        pagelabel = :pagelabel,
        reviewtime = :t
      where id = :id',
      [
        ':id' => $reviewId,
        ':p' => $priority,
        ':c' => $categories,
        ':e' => $entry,
        ':s' => $reviewer,
        ':person_id' => $personId,
        ':pagelabel' => $pagelabel,
        ':t' => TimeStamp::toSQLFormat(TimeStamp::now())
      ]
    );
  }

  public function updateTestReview(
    int $reviewId,
    int $priority,
    string $categories,
    string $entry,
    ?string $reviewer,
    int $personId
  ): void {
    $this->_(
      'update test_reviews
      set
        priority = :p,
        categories = :c,
        entry = :e,
        reviewer = :s,
        person_id = :person_id,
        reviewtime = :t
      where id = :id',
      [
        ':id' => $reviewId,
        ':p' => $priority,
        ':c' => $categories,
        ':e' => $entry,
        ':s' => $reviewer,
        ':person_id' => $personId,
        ':t' => TimeStamp::toSQLFormat(TimeStamp::now())
      ]
    );
  }

  public function unitReviewExists(int $reviewId, int $personId): bool {
    $result = $this->_(
      'select count(*) as count 
     from unit_reviews 
     where id = :id 
       and person_id = :person_id',
      [
        ':id' => $reviewId,
        ':person_id' => $personId
      ],
      true
    );
    return $result && $result[0]['count'] > 0;
  }

  public function testReviewExists(int $reviewId, int $personId): bool {
    $result = $this->_(
      'select count(*) as count 
     from test_reviews 
     where id = :id 
       and person_id = :person_id',
      [
        ':id' => $reviewId,
        ':person_id' => $personId
      ],
      true
    );
    return $result && $result[0]['count'] > 0;
  }

  public function getTestState(int $testId): array {
    $test = $this->_(
      'select tests.laststate from tests where tests.id=:testId',
      [
        ':testId' => $testId
      ]
    );

    return ($test) ? JSON::decode($test['laststate'], true) : [];
  }

  // TODO use data-collection class
  public function getTestSession(int $testId): array {
    $testSession = $this->_(
      'select
        login_sessions.id as login_id,
        logins.mode,
        login_sessions.workspace_id,
        logins.group_name as group_name,
        login_sessions.token as login_token,
        person_sessions.code,
        person_sessions.token as person_token,
        tests.person_id, 
        tests.laststate as "testState",
        tests.id,
        tests.locked,
        tests.running,
        tests.label
      from 
        tests 
        left join person_sessions on person_sessions.id = tests.person_id
        left join login_sessions on person_sessions.login_sessions_id = login_sessions.id
        left join logins on logins.name = login_sessions.name
      where 
        tests.id=:testId',
      [
        ':testId' => $testId
      ]
    );

    if ($testSession == null) {
      throw new HttpError("Test not found", 404);
    }

    $testSession['laststate'] = $this->getTestFullState($testSession);

    return $testSession;
  }

  // TODO use data-collection class for $statePatch (key-vale pairs)
  /**
   * Applies the patch to the state of the test and adds the log entries, in one statement. A patch for the same test
   * that arrives at the same time is applied after this one instead of overwriting it.
   *
   * @param array<array{key: string, content: mixed, timeStamp: int}> $statePatch
   * @param TestLog[] $testLogs
   * @return array<string, mixed> the state of the test after the patch
   */
  public function updateTestState(int $testId, array $statePatch, array $testLogs = []): array {
    [$logRows, $logParams] = $this->testLogRows($testLogs);
    $addLogs = $logRows
      ? ", logs as (
          insert into test_logs (booklet_id, logentry, timestamp)
          select * from (values {$logRows}) as log where exists (select 1 from updated)
        )"
      : '';

    $test = $this->_(
      "with updated as (
          update tests set
            laststate = (case when jsonb_typeof(laststate) = 'object' then laststate else '{}' end)
              || cast(:patch as jsonb),
            timestamp_server = :timestamp
          where id = :testId
          returning laststate
        ){$addLogs}
        select laststate from updated",
      [
        ':testId' => $testId,
        ':patch' => json_encode((object) State::applyPatch($statePatch)['newState']),
        ':timestamp' => TimeStamp::toSQLFormat(TimeStamp::now()),
        ...$logParams
      ]
    );

    if ($test === null) {
      throw new HttpError('Test not found', 404);
    }

    return JSON::decode($test['laststate'], true);
  }

  public function getUnitState(int $testId, string $unitName): array {
    $unitData = $this->_(
      'select units.laststate from units where units.name = :unitname and units.test_id = :testId',
      [
        ':unitname' => $unitName,
        ':testId' => $testId
      ]
    );

    return $unitData ? JSON::decode($unitData['laststate'], true) : [];
  }

  /**
   * Applies the patch to the state of the unit and adds the log entries, in one statement. Each key of the patch
   * replaces the stored one only if it is newer, so patches of the same unit may arrive in any order and at the same
   * time.
   *
   * @param array<array{key: string, content: mixed, timeStamp: int}> $statePatch
   * @param UnitLog[] $unitLogs
   * @return array<string, mixed> the state of the unit after the patch
   */
  public function updateUnitState(
    int $testId,
    string $unitName,
    array $statePatch,
    string $originalUnitId = '',
    array $unitLogs = []
  ): array {
    $patch = State::applyPatch($statePatch);
    [$logRows, $logParams] = $this->unitLogRows($unitLogs);
    $addLogs = $logRows
      ? ", logs as (
          insert into unit_logs (unit_name, test_id, logentry, timestamp)
          select * from (values {$logRows}) as log where exists (select 1 from upserted)
        )"
      : '';

    // todo save states in separate key-value table instead of JSON blob
    $unit = $this->_(
      "with upserted as (
          insert into units (test_id, name, laststate, laststate_update_ts, original_unit_id)
          values (:testId, :unitName, cast(:laststate as jsonb), cast(:updateTs as jsonb), :originalUnitId)
          on conflict (test_id, name) do update set
            laststate = (case when jsonb_typeof(units.laststate) = 'object' then units.laststate else '{}' end)
              || coalesce(
                (
                  select jsonb_object_agg(patch.key, patch.value)
                  from jsonb_each(excluded.laststate) as patch
                  where (excluded.laststate_update_ts ->> patch.key)::numeric
                    > coalesce((units.laststate_update_ts ->> patch.key)::numeric, 0)
                ),
                '{}'
              ),
            laststate_update_ts =
              (case when jsonb_typeof(units.laststate_update_ts) = 'object' then units.laststate_update_ts else '{}' end)
              || coalesce(
                (
                  select jsonb_object_agg(patch.key, patch.value)
                  from jsonb_each(excluded.laststate_update_ts) as patch
                  where (patch.value #>> '{}')::numeric
                    > coalesce((units.laststate_update_ts ->> patch.key)::numeric, 0)
                ),
                '{}'
              )
          returning laststate
        ){$addLogs}
        select laststate from upserted",
      [
        ':testId' => $testId,
        ':unitName' => $unitName,
        ':laststate' => json_encode((object) $patch['newState']),
        ':updateTs' => json_encode((object) $patch['updateTs']),
        ':originalUnitId' => $originalUnitId,
        ...$logParams
      ]
    );

    return JSON::decode($unit['laststate'], true);
  }

  public function lockTest(int $testId): array {
    return $this->changeTestLockStatus($testId, unlock: false);
  }

  public function unlockTest(int $testId): array {
    return $this->changeTestLockStatus($testId, unlock: true);
  }

  private function changeTestLockStatus(int $testId, bool $unlock): array {
    $test = $this->_(
      'update tests set locked = :locked, timestamp_server = :timestamp where id = :id
       returning locked, running, laststate as "testState"',
      [
        ':locked' => $unlock ? '0' : '1',
        ':id' => $testId,
        ':timestamp' => TimeStamp::toSQLFormat(TimeStamp::now())
      ]
    );

    if ($test === null) {
      throw new HttpError('Test not found', 404);
    }

    return $this->getTestFullState($test);
  }

  /* TODO decide on what to do with the different dataTypes per player/unit: the database makes it possible, but the
  application code does treat it like its not possible, because the verona interface does only work with one responseType
  per player/unit */
  public function getDataParts(int $testId, string $unitName): array {
    $result = $this->_(
      'select
          unit_data.part_id,
          unit_data.content,
          unit_data.response_type
        from
          unit_data
        where
          unit_data.unit_name = :unitname
          and unit_data.test_id = :testId
        ',
      [
        ':unitname' => $unitName,
        ':testId' => $testId
      ],
      true
    );

    $unitData = [];
    foreach ($result as $row) {
      $unitData[$row['part_id']] = $row['content'];
    }

    return [
      "dataParts" => $unitData,
      "dataType" => $row['response_type'] ?? '' // TODO see function head
    ];
  }

  /**
   * What the test-taker left behind in the units of a test. Units without anything saved are missing.
   * @return array<string, array{state: array<string, mixed>, dataParts: array<string, string>, dataType: string}> by the
   *   alias of the unit in the booklet
   */
  public function getSavedUnitData(int $testId): array {
    /** @var list<array{name: string, laststate: ?string, part_id: ?string, content: ?string, response_type: ?string}> $rows */
    $rows = $this->_(
      'select
          units.name,
          units.laststate,
          unit_data.part_id,
          unit_data.content,
          unit_data.response_type
        from
          units
          left join unit_data on unit_data.test_id = units.test_id and unit_data.unit_name = units.name
        where
          units.test_id = :testId',
      [':testId' => $testId],
      true
    );

    $units = [];
    foreach ($rows as $row) {
      $units[$row['name']] ??= [
        'state' => $row['laststate'] ? JSON::decode($row['laststate'], true) : [],
        'dataParts' => [],
        'dataType' => ''
      ];
      if ($row['part_id'] !== null) {
        $units[$row['name']]['dataParts'][$row['part_id']] = $row['content'];
        $units[$row['name']]['dataType'] = $row['response_type'] ?? '';
      }
    }
    return $units;
  }

  public function updateDataParts(
    int $testId,
    string $unitName,
    array $dataParts,
    string $type,
    int $timestamp
  ): void {
    if (empty($dataParts)) {
      $unit = $this->_(
        'select 1 from units where test_id = :testId and name = :unitName',
        [':testId' => $testId, ':unitName' => $unitName]
      );
      if ($unit === null) {
        throw self::unitNotFound();
      }
      return;
    }

    $rows = [];
    $params = [
      ':unitName' => $unitName,
      ':testId' => $testId,
      ':ts' => $timestamp,
      ':responseType' => $type
    ];
    foreach (array_keys($dataParts) as $index => $partId) {
      $rows[] = "(:unitName, :testId, :partId{$index}, :content{$index}, :ts, :responseType)";
      $params[":partId{$index}"] = $partId;
      $params[":content{$index}"] = $dataParts[$partId];
    }

    try {
      $this->_(
        'insert into unit_data (unit_name, test_id, part_id, content, ts, response_type)
          values ' . implode(', ', $rows) . '
          on conflict (part_id, test_id, unit_name) do update set
            content = excluded.content,
            ts = excluded.ts,
            response_type = excluded.response_type
          where unit_data.ts < excluded.ts',
        $params
      );
    } catch (Exception $exception) {
      // foreign_key_violation: the unit does not exist
      if ($exception->getPrevious() instanceof PDOException and $exception->getPrevious()->getCode() === '23503') {
        throw self::unitNotFound();
      }
      throw $exception;
    }
  }

  private static function unitNotFound(): HttpError {
    return new HttpError(
      'Unit response could not be saved because the unit does not exist (yet). Please try again.',
      404,
      'Unit not found'
    );
  }

  // TODO unit test
  public function deleteAttachmentDataPart(string $partId): void {
    // unitId is not necessary for identification, because partId contains unitName and TestId in case of attachments
    $this->_(
      'delete from unit_data where part_id = :partId',
      [':partId' => $partId]
    );
  }

  /**
   * @param UnitLog[] $unitLogs
   */
  public function addUnitLogs(array $unitLogs): void {
    [$rows, $params] = $this->unitLogRows($unitLogs);
    if (!$rows) {
      return;
    }

    $this->_("insert into unit_logs (unit_name, test_id, logentry, timestamp) values {$rows}", $params);
  }

  /**
   * @param UnitLog[] $unitLogs
   * @return array{string, array<string, mixed>} the rows of a VALUES list and their parameters
   */
  private function unitLogRows(array $unitLogs): array {
    foreach ($unitLogs as $unitLog) {
      if (!$unitLog instanceof UnitLog) {
        throw new InvalidArgumentException('All array elements must be UnitLog instances');
      }
    }

    $rows = [];
    $params = [];
    foreach (array_values($unitLogs) as $index => $log) {
      $rows[] =
        "(cast(:logUnitName{$index} as text), cast(:logTestId{$index} as bigint), " .
        "cast(:logEntry{$index} as text), cast(:logTimestamp{$index} as bigint))";
      $params[":logUnitName{$index}"] = $log->unitName;
      $params[":logTestId{$index}"] = $log->testId;
      $params[":logEntry{$index}"] = $log->logKey . ($log->logContent ? ' = ' . $log->logContent : '');
      $params[":logTimestamp{$index}"] = $log->timestamp;
    }

    return [implode(', ', $rows), $params];
  }

  /**
   * @param TestLog[] $testLogs
   */
  public function addTestLogs(array $testLogs): void {
    [$rows, $params] = $this->testLogRows($testLogs);
    if (!$rows) {
      return;
    }

    $this->_("insert into test_logs (booklet_id, logentry, timestamp) values {$rows}", $params);
  }

  /**
   * @param TestLog[] $testLogs
   * @return array{string, array<string, mixed>} the rows of a VALUES list and their parameters
   */
  private function testLogRows(array $testLogs): array {
    foreach ($testLogs as $testLog) {
      if (!$testLog instanceof TestLog) {
        throw new InvalidArgumentException('All array elements must be TestLog instances');
      }
    }

    $rows = [];
    $params = [];
    foreach (array_values($testLogs) as $index => $log) {
      $rows[] = "(cast(:logTestId{$index} as bigint), cast(:logEntry{$index} as text), cast(:logTimestamp{$index} as bigint))";
      $params[":logTestId{$index}"] = $log->testId;
      $params[":logEntry{$index}"] = $log->logKey . ($log->logContent ? ' : ' . $log->logContent : '');
      $params[":logTimestamp{$index}"] = $log->timestamp;
    }

    return [implode(', ', $rows), $params];
  }

  // TODO unit test
  public function setTestRunning(int $testId): void {
    $this->_(
      'update tests set running = :running , timestamp_server = :timestamp where id = :id',
      [
        ':running' => '1',
        ':id' => $testId,
        ':timestamp' => TimeStamp::toSQLFormat(TimeStamp::now())
      ]
    );
  }

  public function getCommands(int $testId, ?int $lastCommandId = null): array {
    $sql = "select * from test_commands where test_id = :test_id and executed = false order by timestamp";
    $replacements = [':test_id' => $testId];
    if ($lastCommandId) {
      $replacements[':last_id'] = $lastCommandId;
      $sql = str_replace(
        'where',
        // the id alone does not identify a row: one command sent to several tests shares its id across them
        'where timestamp > (select timestamp from test_commands where id = :last_id and test_id = :test_id) and ',
        $sql
      );
    }

    $commands = [];
    foreach ($this->_($sql, $replacements, true) as $line) {
      $commands[] = new Command(
        (int) $line['id'],
        $line['keyword'],
        TimeStamp::fromSQLFormat($line['timestamp']),
        ...JSON::decode($line['parameter'], true)
      );
    }
    return $commands;
  }

  public function setCommandExecuted(int $testId, int $commandId): bool {
    $command = $this->_(
      'select executed from test_commands where test_id = :testId and id = :commandId',
      [':testId' => $testId, ':commandId' => $commandId]
    );

    if (!$command) {
      throw new HttpError("Command `$commandId` not found on test `$testId`", 404);
    }

    if ($command['executed']) {
      return false;
    }

    $this->_(
      'update test_commands set executed = true where test_id = :testId and id = :commandId',
      [':testId' => $testId, ':commandId' => $commandId]
    );

    return true;
  }

}
