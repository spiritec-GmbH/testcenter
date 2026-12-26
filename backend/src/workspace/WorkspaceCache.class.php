<?php

/** @noinspection PhpUnhandledExceptionInspection */
declare(strict_types=1);

class WorkspaceCache {
  protected array $cachedFiles = [];
  protected array $duplicates = [];
  protected array $used = [];
  protected Workspace $workspace;
  /** @var array<string, array<string, list<string>>> type => id => names of the files claiming it; groups case-folded */
  protected array $claimedGlobalIds = ['login' => [], 'group' => []];
  /** @var array<string, true> names of the files that claimed their logins and groups, as keys */
  protected array $claimingFileNames = [];
  protected ?array $assetOriginalNames = null;

  function __construct(Workspace $workspace) {
    $this->workspace = $workspace;
    $this->initializeFilesArray();
  }

  public function loadFiles(): void {
    foreach (Workspace::subFolders as $type) {
      $directory = $this->workspace->getStorageDirectory()->createSubdirectory($type);
      $files = array_reverse($this->workspace->listFilesOfType($type), true);

      foreach ($files as $fileName => $fileInfo) {
        $this->addFile($type, Workspace::loadAndValidateFile($directory->createFilePath($fileName), $type, $fileInfo));
      }
    }
  }

  /** Validates all cached files; they have to come with their content. */
  public function validate(): void {
    $files = [];
    foreach ($this->cachedFiles as $fileSet) {
      /** @var File $file */
      foreach ($fileSet as $file) {
        $file->crossValidate($this);
        $files[] = $file;
      }
    }

    $this->rejectSecondWidgetsForAModel($files);
    $this->rejectResourcesTakingTheSameName($files);
    $this->markUnusedItems($files);
  }

  /**
   * Cross-validates files that are about to be stored against the cached files, and checks whether they are used.
   * What stored files refer to is passed in, as it comes from the database.
   * @param list<File> $files the files that are depended on come first
   * @param array<string, array<string, true>> $usedByStoredFiles type => upper-case id => true
   */
  public function validateNewFiles(array $files, array $usedByStoredFiles): void {
    foreach ($files as $file) {
      $file->crossValidate($this);
    }

    $this->rejectSecondWidgetsForAModel($files);
    $this->rejectResourcesTakingTheSameName($files);
    $this->markUnusedItems($files, $usedByStoredFiles);
  }

  /**
   * See ResourceFile::getTakenNames: e.g. the package `foo.itcr.zip` and a resource `foo` can't be stored together,
   * nor can `foo.itcr.zip` and `foo.ITCR.ZIP`.
   * @param list<File> $filesToReport the resources among them get the error; all cached resources count
   */
  private function rejectResourcesTakingTheSameName(array $filesToReport): void {
    $resourcesToReport = array_filter($filesToReport, static fn(File $file): bool => $file->getType() === 'Resource');

    /** @var array<string, true> $resourceNames */
    $resourceNames = [];
    /** @var FileData $resource */
    foreach ($this->cachedFiles['Resource'] ?? [] as $resource) {
      $resourceNames[$resource->getName()] = true;
    }

    /** @var array<string, list<string>> $takenBy taken name => names of the resources taking it */
    $takenBy = [];
    foreach (array_keys($resourceNames) as $resourceName) {
      foreach (ResourceFile::getTakenNames((string) $resourceName) as $takenName) {
        $takenBy[$takenName][] = (string) $resourceName;
      }
    }

    foreach ($resourcesToReport as $resource) {
      $others = [];
      foreach (ResourceFile::getTakenNames($resource->getName()) as $takenName) {
        array_push($others, ...array_diff($takenBy[$takenName], [$resource->getName()]));
      }
      if ($others) {
        $others = array_unique($others);
        sort($others, SORT_STRING);
        $others = implode('`, `', $others);
        $resource->report(
          'error',
          "Can not be stored together with `$others`: a package also takes its file name without the extension."
        );
      }
    }
  }

  /**
   * Temporary, see Workspace::getWidgets: widgets are found by model, so with two widgets for a model (each in any
   * number of versions) the one delivered would be a guess. The check runs at upload and initialization only: after
   * deleting one of two such widgets, the other stays invalid until it is uploaded again.
   * @param list<File> $filesToReport the widgets among them get the error; all cached widgets count
   */
  private function rejectSecondWidgetsForAModel(array $filesToReport): void {
    /** @var array<string, array<string, list<FileData>>> $widgetsByModel model => module id => files */
    $widgetsByModel = [];
    /** @var FileData $resource */
    foreach ($this->cachedFiles['Resource'] ?? [] as $resource) {
      // a widget that is invalid for another reason is never delivered, so it can't be confused with the others
      if ($resource->getVeronaModuleType() !== 'widget' or !$resource->getVeronaModel() or !$resource->isValid()) {
        continue;
      }
      $widgetsByModel[$resource->getVeronaModel()][$resource->getVeronaModuleId()][] = $resource;
    }
    foreach ($widgetsByModel as $model => $widgets) {
      if (count($widgets) < 2) {
        continue;
      }
      $moduleIds = implode('`, `', array_keys($widgets));
      foreach (array_merge(...array_values($widgets)) as $widget) {
        if (in_array($widget, $filesToReport, true)) {
          $widget->report('error', "Only one widget per model allowed: `$moduleIds` are all widgets for `$model`.");
        }
      }
    }
  }

  public function getId(): int {
    return $this->workspace->getId();
  }

  public function getFiles(bool $flat = false): array {
    if (!$flat) {
      return $this->cachedFiles;
    }

    $files = [];

    foreach ($this->cachedFiles as $fileSet) {
      foreach ($fileSet as /** @var File */ $file) {
        $files[(string) $file->getPath()] = $file;
      }
    }

    return $files;
  }

  public function getDuplicateId(FileData $file): ?string {
    return $this->duplicates["{$file->getType()}/{$file->getName()}"] ?? null;
  }

  public function getFile(string $type, string $fileId): ?FileData {
    return $this->cachedFiles[$type][$fileId] ?? null;
  }

  public function getResource(string $resourceId): ?FileData {
    return $this->cachedFiles['Resource'][$resourceId] ?? null;
  }

  public function getUnit(string $unitId): ?FileData {
    return $this->cachedFiles['Unit'][$unitId] ?? null;
  }

  public function getBooklet(string $bookletId): ?FileData {
    return $this->cachedFiles['Booklet'][$bookletId] ?? null;
  }

  public function getSysCheck(string $sysCheckId): ?FileData {
    return $this->cachedFiles['SysCheck'][$sysCheckId] ?? null;
  }

  /** Stored files only need their metadata; files that are validated come with their content. */
  public function addFile(string $type, FileData $file, $overwriteAllowed = false): string {
    $index = $file->getId();

    if (isset($this->cachedFiles[$type][$index])) {
      $duplicate = $this->cachedFiles[$type][$index];

      if (!$overwriteAllowed or ($file->getName() !== $duplicate->getName())) {
        $index = md5(microtime());
        $this->duplicates["{$file->getType()}/{$file->getName()}"] = $index;
      }
    }

    $this->cachedFiles[$type][$index] = $file;

    return "$type/{$file->getId()}";
  }

  /**
   * @param list<File> $files
   * @param array<string, array<string, true>> $usedByStoredFiles type => upper-case id => true
   */
  private function markUnusedItems(array $files, array $usedByStoredFiles = []): void {
    $used = $usedByStoredFiles;

    foreach ($files as $file) {
      if ($file::canBeRelationSubject) {
        /** @var FileRelation $relation */
        foreach ($file->getRelations() as $relation) {
          $used[$relation->getTargetType()][strtoupper($relation->getTargetName())] = true;
        }
      }
    }

    foreach ($files as $file) {
      if ($file::canBeRelationObject and !isset($used[$file->getType()][strtoupper($file->getId())])) {
        $file->report('warning', "{$file->getType()} is never used");
      }
    }
  }

  private function initializeFilesArray(): void {
    foreach (Workspace::subFolders as $type) {
      $this->cachedFiles[$type] = [];
    }
  }

  /**
   * Claims the logins and groups of a Testtakers file and finds where they are taken already: by the files that claimed
   * theirs in this cache before, and by stored files in any workspace - except the stored versions of the files that
   * claimed theirs here so far, as they are replaced. Group names compare without regard to case, as the database does.
   * @param list<string> $loginNames
   * @param list<string> $groupNames
   * @return list<array{id: string, type: string, source: string, workspace_id: int, workspace_name: ?string}>
   *   logins first
   */
  public function claimGlobalIds(string $fileName, array $loginNames, array $groupNames): array {
    /** @var array<string, array<string, string>> $ownIds type => id as compared => id as given */
    $ownIds = ['login' => [], 'group' => []];
    foreach ($loginNames as $loginName) {
      $ownIds['login'][(string) $loginName] = (string) $loginName;
    }
    foreach ($groupNames as $groupName) {
      $ownIds['group'][self::foldCase((string) $groupName)] = (string) $groupName;
    }

    $takenHere = $this->findClaimedByOthers($fileName, $ownIds);

    foreach ($ownIds as $type => $ids) {
      foreach (array_keys($ids) as $comparedId) {
        $this->claimedGlobalIds[$type][$comparedId][] = $fileName;
      }
    }
    $this->claimingFileNames[$fileName] = true;

    $takenStored = $this->findStoredUnlessReplaced($ownIds);

    return [...$takenHere['login'], ...$takenStored['login'], ...$takenHere['group'], ...$takenStored['group']];
  }

  /**
   * @param array<string, array<string, string>> $ownIds type => id as compared => id as given
   * @return array<string, list<array{id: string, type: string, source: string, workspace_id: int, workspace_name: ?string}>>
   */
  private function findClaimedByOthers(string $fileName, array $ownIds): array {
    $taken = ['login' => [], 'group' => []];
    foreach ($ownIds as $type => $ids) {
      foreach ($ids as $comparedId => $id) {
        $otherFileNames = array_diff($this->claimedGlobalIds[$type][$comparedId] ?? [], [$fileName]);
        foreach ($otherFileNames as $otherFileName) {
          $taken[$type][] = self::takenId($id, $type, $otherFileName, $this->getId(), null);
        }
      }
    }
    return $taken;
  }

  /**
   * @param array<string, array<string, string>> $ownIds type => id as compared => id as given
   * @return array<string, list<array{id: string, type: string, source: string, workspace_id: int, workspace_name: ?string}>>
   */
  private function findStoredUnlessReplaced(array $ownIds): array {
    $stored = $this->workspace->workspaceDAO->findTakenGlobalIds(
      array_values($ownIds['login']),
      array_values($ownIds['group'])
    );
    $taken = ['login' => [], 'group' => []];
    foreach ($stored as $storedId) {
      $replaced =
        $storedId['workspace_id'] === $this->getId() && array_key_exists($storedId['source'], $this->claimingFileNames);
      if ($replaced) {
        continue;
      }
      $type = $storedId['type'];
      $comparedId = $type === 'group' ? self::foldCase($storedId['id']) : $storedId['id'];
      $taken[$type][] = self::takenId(
        $ownIds[$type][$comparedId] ?? $storedId['id'],
        $type,
        $storedId['source'],
        $storedId['workspace_id'],
        $storedId['workspace_name']
      );
    }
    return $taken;
  }

  /** @return array{id: string, type: string, source: string, workspace_id: int, workspace_name: ?string} */
  private static function takenId(
    string $id,
    string $type,
    string $source,
    int $workspaceId,
    ?string $workspaceName
  ): array {
    return [
      'id' => $id,
      'type' => $type,
      'source' => $source,
      'workspace_id' => $workspaceId,
      'workspace_name' => $workspaceName
    ];
  }

  /** Approximates the database's case-insensitive collation of group names (german2_ci) */
  private static function foldCase(string $id): string {
    return mb_convert_case($id, MB_CASE_FOLD, 'UTF-8');
  }

  public function hasAsset(string $originalName): bool {
    if ($this->assetOriginalNames === null) {
      $this->assetOriginalNames = [];
      foreach ((new AssetDAO())->getAllAssets() as $asset) {
        $this->assetOriginalNames[$asset['original_name']] = true;
      }
    }

    return isset($this->assetOriginalNames[$originalName]);
  }
}
