<?php
declare(strict_types=1);
/** @noinspection PhpUnhandledExceptionInspection */

use PHPUnit\Framework\TestCase;

require_once "test/unit/test-helper/AssertsArraysIgnoringOrder.php";

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class WorkspaceDAOTest extends TestCase {
  use AssertsArraysIgnoringOrder;

  private WorkspaceDAO $dbc;

  function setUp(): void {
    require_once "test/unit/TestDB.class.php";

    TestDB::setUp();
    $this->dbc = new WorkspaceDAO(1);
    $this->dbc->runFile(ROOT_DIR . '/backend/test/unit/testdata.sql');
  }

  public function test_refreshPlannerStatistics(): void {
    $this->dbc->_('analyze files, logins');
    // written past the DAO, so it does not know files changed
    $this->dbc->_("delete from files where name = 'Booklet-no-test.xml'");
    $this->dbc->deleteLoginSource('testdata.sql');

    $this->dbc->refreshPlannerStatistics();

    static::assertSame($this->countRows('logins'), $this->estimateRows('logins'));
    static::assertSame($this->countRows('files') + 1, $this->estimateRows('files'));
  }

  private function countRows(string $table): int {
    return (int) $this->dbc->_("select count(*) from $table")['count'];
  }

  private function estimateRows(string $table): int {
    return (int) $this->dbc->_('select reltuples from pg_class where relname = :table', [':table' => $table])['reltuples'];
  }

  public function test_findTakenGlobalIds(): void {
    $this->dbc->_(
      "insert into workspaces (id, name, workspace_hash, content_type) values (2, 'other_workspace', '', 'mixed')"
    );
    $quotedLogin = 'a "quoted", {braced} \\ login';
    (new WorkspaceDAO(2))->addLoginSource(
      'other.xml',
      new LoginArray(
        new Login('Test', 'pw', 'run-hot-return', 'Other_Group', 'Other Group', []),
        new Login($quotedLogin, 'pw', 'run-hot-return', 'Other_Group', 'Other Group', [])
      )
    );

    $result = $this->dbc->findTakenGlobalIds(['test', 'unknown_login', $quotedLogin], [
      'SAMPLE_GROUP',
      'other_group',
      'unknown_group'
    ]);

    $taken = static fn(string $id, string $type, string $source, int $wsId, string $wsName): array => [
      'id' => $id,
      'type' => $type,
      'source' => $source,
      'workspace_id' => $wsId,
      'workspace_name' => $wsName
    ];
    $this->assertSameIgnoringOrder(
      [
        // login names compare exactly: `Test` on workspace 2 is another login than `test`
        $taken('test', 'login', 'testdata.sql', 1, 'example_workspace'),
        $taken($quotedLogin, 'login', 'other.xml', 2, 'other_workspace'),
        // group names compare without regard to case, and are found once per file
        $taken('sample_group', 'group', 'testdata.sql', 1, 'example_workspace'),
        $taken('Other_Group', 'group', 'other.xml', 2, 'other_workspace')
      ],
      $result
    );
    static::assertSame([], $this->dbc->findTakenGlobalIds([], []));
  }

  public function test_getWorkspaceName(): void {
    $result = $this->dbc->getWorkspaceName(1);
    $expectation = 'example_workspace';
    static::assertEquals($expectation, $result);
  }

  // TODO make a test for adding
  public function test_storeFileMeta_overwrite(): void {
    SystemConfig::$xmlSchema_validation = true;
    $file = XMLFileBooklet::fromString('<Booklet><Metadata><Id>BOOKLET.SAMPLE-1</Id><Label>l</Label></Metadata><Units><Unit label="l" id="x_unit" /></Units></Booklet>', 'Booklet.xml');

    $this->dbc->storeFile($file);
    $files = $this->dbc->_("select *, 'ignore' as validation_report from files where type = 'Booklet'", [], true);
    $expectation = [
      [
        'workspace_id' => 1,
        'name' => 'Booklet-no-test.xml',
        'id' => 'BOOKLET.NO.TEST',
        'version_mayor' => null,
        'version_minor' => null,
        'version_patch' => null,
        'version_label' => null,
        'label' => 'Booklet without test',
        'description' => 'No test yet',
        'type' => 'Booklet',
        'verona_module_type' => null,
        'verona_version' => null,
        'verona_module_id' => null,
        'verona_model' => '',
        'is_valid' => false,
        'validation_report' => 'ignore',
        'modification_ts' => '2023-01-16 08:00:00+00',
        'size' => 195,
        'context_data' => null
      ],
      [
        'workspace_id' => 1,
        'name' => 'Booklet.xml',
        'id' => 'BOOKLET.SAMPLE-1',
        'version_mayor' => 0,
        'version_minor' => 0,
        'version_patch' => 0,
        'version_label' => '',
        'label' => 'l',
        'description' => '',
        'type' => 'Booklet',
        'verona_module_type' => '',
        'verona_version' => '',
        'verona_module_id' => '',
        'verona_model' => '',
        'is_valid' => false,
        'validation_report' => 'ignore',
        'modification_ts' => '1970-01-01 00:00:01+00',
        'size' => 0,
        'context_data' => 'a:0:{}'
      ]
    ];
    static::assertEquals($expectation, $files);
  }

  public function test_storeAndRestoreVeronaModel(): void {
    $this->dbc->storeFile(new ResourceFile(new FileData(
      path: StoragePath::fromString('ws_1/Resource/periodic-system-select-widget-1.1.html'),
      type: 'Resource',
      id: 'PERIODIC-SYSTEM-SELECT-WIDGET-1.1',
      veronaModuleType: 'widget',
      veronaModuleId: 'periodic-system-select-widget',
      veronaModel: 'PERIODIC_TABLE'
    )));

    $stored = $this->dbc->getFileById('PERIODIC-SYSTEM-SELECT-WIDGET-1.1', 'Resource');

    static::assertEquals('widget', $stored->getVeronaModuleType());
    static::assertEquals('PERIODIC_TABLE', $stored->getVeronaModel());
  }

  public function test_getWidgets(): void {
    $storeWidget = function (string $name, string $model, int $major, int $minor, array $errors = []): void {
      $this->dbc->storeFile(new ResourceFile(new FileData(
        path: StoragePath::fromString("ws_1/Resource/$name"),
        type: 'Resource',
        id: strtoupper($name),
        label: "Label of $name",
        validationReport: ['error' => $errors],
        veronaModuleType: 'widget',
        veronaModuleId: $model,
        versionMayor: $major,
        versionMinor: $minor,
        veronaModel: $model
      )));
    };
    $storeWidget('periodic-1.9.html', 'PERIODIC_TABLE', 1, 9);
    $storeWidget('periodic-1.10.html', 'PERIODIC_TABLE', 1, 10);
    $storeWidget('periodic-2.0.html', 'PERIODIC_TABLE', 2, 0, ['an error']);
    $storeWidget('molecules-1.0.html', 'MOLECULE_EDITOR', 1, 0);
    $this->dbc->storeFile(new ResourceFile(new FileData(
      path: StoragePath::fromString('ws_1/Resource/iqb-player-aspect-3.1.html'),
      type: 'Resource',
      id: 'IQB-PLAYER-ASPECT-3.1',
      veronaModuleType: 'player',
      veronaModel: 'aspect-unit-definition@>=4.0 <=4.13'
    )));

    static::assertEquals(
      [
        'MOLECULE_EDITOR' => ['path' => 'v1/Resource/molecules-1.0.html', 'label' => 'Label of molecules-1.0.html'],
        'PERIODIC_TABLE' => ['path' => 'v1/Resource/periodic-1.10.html', 'label' => 'Label of periodic-1.10.html']
      ],
      $this->dbc->getWidgets()
    );
  }

  public function test_getLatestResourceModificationTime(): void {
    $this->dbc->_(
      "insert into files(workspace_id, name, id, type, modification_ts, is_valid, size)
        values
          (1, 'old.png', 'OLD.PNG', 'Resource', '2030-01-01 10:00:00+00:00', true, 1),
          (1, 'new.png', 'NEW.PNG', 'Resource', '2030-01-02 10:00:00+00:00', false, 1),
          (1, 'unit.xml', 'UNIT', 'Unit', '2030-01-03 10:00:00+00:00', true, 1)"
    );

    static::assertSame(1893578400, $this->dbc->getLatestResourceModificationTime());
  }

  public function test_getUnitsOfTest(): void {
    $storeUnit = function (string $name, array $errors = []): void {
      $this->dbc->storeFile(new XMLFileUnit(new FileData(
        path: StoragePath::fromString("ws_1/Unit/$name.xml"),
        type: 'Unit',
        id: strtoupper("unit.$name"),
        validationReport: ['error' => $errors]
      )));
    };
    $storeUnit('own');
    $storeUnit('ref');
    $storeUnit('broken', ['an error']);
    $storeUnit('elsewhere');
    $this->dbc->_(
      "insert into file_relations(workspace_id, subject_name, subject_type, relationship_type, object_type, object_name)
        values
          (1, 'Booklet.xml', 'Booklet', 'containsUnit', 'Unit', 'own.xml'),
          (1, 'Booklet.xml', 'Booklet', 'containsUnit', 'Unit', 'ref.xml'),
          (1, 'Booklet.xml', 'Booklet', 'containsUnit', 'Unit', 'broken.xml'),
          (1, 'own.xml', 'Unit', 'usesPlayer', 'Resource', 'verona-player-simple-6.0.html'),
          (1, 'ref.xml', 'Unit', 'usesPlayer', 'Resource', 'missnamed-player-simple-4.1.5.html'),
          (1, 'ref.xml', 'Unit', 'isDefinedBy', 'Resource', 'content.voud')"
    );

    $units = array_map(
      static fn(array $unit): array => [$unit['file']->getId(), $unit['playerId'], $unit['hasDefinitionFile']],
      $this->dbc->getUnitsOfTest(2)
    );
    $this->assertSameIgnoringOrder(
      [
        ['UNIT.OWN', 'verona-player-simple-4.0.html', false],
        ['UNIT.REF', 'missnamed-player-simple-4.1', true]
      ],
      $units
    );
    static::assertEquals([], $this->dbc->getUnitsOfTest(999));
    static::assertEquals([], (new WorkspaceDAO(2))->getUnitsOfTest(2));
  }

  public function test_getRelations(): void {
    $this->dbc->_(
      "insert into files(workspace_id, name, id, type, modification_ts, is_valid, size)
        values (1, 'unit.xml', 'UNIT', 'Unit', '2023-01-16 09:00:00+01:00', true, 1)"
    );
    $this->dbc->_(
      "insert into file_relations(workspace_id, subject_name, subject_type, relationship_type, object_type, object_name)
        values
          (1, 'unit.xml', 'Unit', 'usesPlayer', 'Resource', 'verona-player-simple-6.0.html'),
          (1, 'Booklet.xml', 'Booklet', 'containsUnit', 'Unit', 'unit.xml')"
    );

    static::assertEquals(
      [
        [
          'subject_type' => 'Unit',
          'subject_name' => 'unit.xml',
          'object_type' => 'Resource',
          'object_id' => 'verona-player-simple-4.0.html'
        ]
      ],
      $this->dbc->getRelations(['Unit'])
    );
    static::assertEquals([], $this->dbc->getRelations([]));
  }

  public function test_addLoginSource(): void {
    $logins = new LoginArray(
      new Login('first', 'some', 'run-hot-return', 'grp', 'Grp', [], 1, 1000000, 200000, 0, (object) ['some' => 'thing']),
      new Login('second', 'thing', 'run-hot-return', 'grp', 'Grp', [], 1, 1000000, 0, 0, (object) ['some' => 'thing']),
      new Login('else', 'thing', 'run-hot-return', 'grp', 'Grp', [], 1, 0, 200000, 10),
      new Login('evil\'; select * from users; characters"  ', 'thing', 'run-hot-return', 'grp', 'Grp', [], 1, 1000000, 200000, 0, (object) ['some \' evil' => 'thing'])
    );
    $this->dbc->addLoginSource('unit-test', $logins);
    $insertedLogins = $this->dbc->_("select count(*) as count from logins where source='unit-test'")['count'];
    static::assertEquals(4, $insertedLogins);
  }

  public function test_addLoginSource_updatesValidUntilOfTheSourcesPersonSessions(): void {
    $this->dbc->addLoginSource(
      'other.xml',
      new LoginArray(
        new Login('other_login', 'pw', 'run-hot-return', 'sample_group', 'Sample Group', [], 1, 1900000000)
      )
    );
    $this->dbc->_("
      insert into login_sessions (name, workspace_id, group_name, token)
        values ('other_login', 1, 'sample_group', 'other_login_token')
    ");
    $this->dbc->_("
      insert into person_sessions (code, login_sessions_id, valid_until, token, name_suffix)
        select 'zzz', id, '2001-01-01 00:00:00+00', 'other-person-token', '' from login_sessions where name = 'other_login'
    ");

    $this->dbc->updateLoginSource(
      'testdata.sql',
      new LoginArray(
        new Login('sample_user', 'pw', 'run-hot-return', 'sample_group', 'Sample Group', [], 1, 1800000000)
      )
    );

    $validUntil = $this->dbc->_("
      select person_sessions.code, person_sessions.valid_until
        from person_sessions join login_sessions on person_sessions.login_sessions_id = login_sessions.id
        where login_sessions.name in ('sample_user', 'other_login')
        order by person_sessions.code
      ", [], true);
    static::assertSame(
      [
        ['code' => 'xxx', 'valid_until' => '2027-01-15 08:00:00+00'],
        ['code' => 'yyy', 'valid_until' => '2027-01-15 08:00:00+00'],
        // a login of another source keeps its sessions' validity, even where it differs
        ['code' => 'zzz', 'valid_until' => '2001-01-01 00:00:00+00']
      ],
      $validUntil
    );
  }

  public function test_updateContentTypeBasedOnRemainingTesttakers(): void {
    $contentType = fn(): string => $this->dbc->_('select content_type from workspaces where id = 1')['content_type'];
    $this->dbc->_("update workspaces set content_type = 'test' where id = 1");

    $this->dbc->updateContentTypeBasedOnRemainingTesttakers();
    static::assertSame('mixed', $contentType(), 'no Testtakers file');

    $this->dbc->_("
      insert into files (workspace_id, name, id, label, description, type, modification_ts, is_valid, size)
        values (1, 'testdata.sql', 'TESTDATA.SQL', 'l', 'd', 'Testtakers', '2023-01-16 09:00:00+01:00', true, 1)
    ");
    $this->dbc->updateContentTypeBasedOnRemainingTesttakers();
    static::assertSame('test', $contentType(), 'no login for system checks');

    $this->dbc->_("update logins set mode = 'sys-check-login' where name = 'sample_user'");
    $this->dbc->updateContentTypeBasedOnRemainingTesttakers();
    static::assertSame('sysCheck', $contentType(), 'a login for system checks');

    $this->dbc->_("update files set is_valid = false where name = 'testdata.sql'");
    $this->dbc->updateContentTypeBasedOnRemainingTesttakers();
    static::assertSame('mixed', $contentType(), 'logins of an invalid file do not count');
  }

  public function test_lockWorkspace(): void {
    $lockedAt = $this->dbc->lockWorkspace();
    $this->assertNotNull($lockedAt);
    $this->assertNull($this->dbc->lockWorkspace());

    $this->dbc->unlockWorkspace($lockedAt);
    $this->assertNotNull($this->dbc->lockWorkspace());
  }

  public function test_lockWorkspace_takesOverAbandonedLock(): void {
    $this->dbc->_("UPDATE workspaces SET locked_at = now() - INTERVAL '13 minutes' WHERE id = 1");

    $this->assertNotNull($this->dbc->lockWorkspace());
  }

  public function test_unlockWorkspace_leavesLockTakenOverByAnotherRequest(): void {
    $abandonedAt = $this->dbc->_(
      "UPDATE workspaces SET locked_at = now() - INTERVAL '13 minutes' WHERE id = 1 RETURNING locked_at"
    )['locked_at'];
    $this->dbc->lockWorkspace();

    $this->dbc->unlockWorkspace($abandonedAt);

    $this->assertNull($this->dbc->lockWorkspace());
  }
}
