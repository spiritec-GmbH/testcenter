<?php
declare(strict_types=1);
/** @noinspection PhpUnhandledExceptionInspection */

class SystemConfig {
  public static string $database_host;
  public static string $database_name;
  public static string $database_password;
  public static int $database_port;
  public static string $database_user;
  public static bool $database_persistentConnections = false;
  public static string $fileServer_url = "";
  public static string $broadcaster_url = "";
  public static string $cacheServer_host = "";
  public static int $cacheServer_port;
  public static string $cacheServer_password = "";
  public static bool $cacheServer_includeFiles = false;
  public static array $bruteForceProtection_sessions = [];
  public static string $password_salt = "t";
  public static string $system_timezone = 'Europe/Berlin';
  public static bool $debug_useInsecurePasswords = false;
  public static bool $debug_useStaticTokens = false;
  public static string $debug_useStaticTime = 'now';
  public static bool $debug_allowTestMode = false;
  public static string $language_dateFormat = 'd/m/Y H:i';
  public static bool $xmlSchema_validation = true;
  /** local directory of downloaded XSD files, outside the storage; the image ships the known ones there */
  public static string $xmlSchema_cacheDir;
  /**
   * outermost segment of every stored file's location: for the filesystem driver a directory, for S3 the first
   * segment of every key; test mode switches it, so its files stay apart from the real ones
   */
  public static string $storage_root;
  public static StorageDriverConfig $storage_driver;
  public static DeliveryMethodConfig $delivery_method;
  public static string $server_key = 'Secret';
  /** signs the tokens in the addresses of the files of the tests (see FileToken) */
  public static string $fileToken_key;
  public static int $fileToken_windowMinutes = 360;
  // TODO server URL
  public static int $password_min_length;
  public static string $password_pattern;
  public static string $admin_init_password;
  public static bool $login_requirePassword = false;

  /**
   * package.json and definitions/compatibility.json, read on first use: most requests need neither, and reading them
   * costs more than all environment variables together (open_basedir resolves every path)
   */
  private static ?object $packageJson = null;
  private static ?array $compatibility = null;

  /**
   * @param array<string, array<string, mixed>> $config section name => key => value
   * @throws Exception if a section and key name no configuration property
   */
  public static function apply(array $config): void {
    foreach ($config as $sectionName => $section) {
      foreach ($section as $key => $value) {
        $propertyKey = "{$sectionName}_$key";
        if (!property_exists(self::class, $propertyKey)) {
          throw new Exception("Unknown configuration key `[$sectionName] $key`: no property `$propertyKey` exists.");
        }
        if ($propertyKey == 'bruteForceProtection_sessions' && is_string($value)) {
          $value = array_values(array_filter(explode(' ', trim($value))));
        }
        self::$$propertyKey = $value;
      }
    }

    self::verifyClassProperties();
  }

  private static function verifyClassProperties(): void {
    // the public properties only: the private ones are caches, filled on first use
    foreach ((new ReflectionClass(self::class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
      if (!$property->isInitialized()) {
        throw new Exception("Application config parameter is missing: {$property->getName()}!");
      }
    }
  }

  /**
   * @return array{
   *   name: string,
   *   host: string,
   *   port: int,
   *   user: string,
   *   password: string,
   *   persistentConnections: bool
   * } the `database` section
   */
  public static function readDatabaseEnvironment(): array {
    return [
      'name' => self::stringEnv('DB_DATABASE'),
      'host' => self::stringEnv('DB_HOST'),
      'port' => (int) self::stringEnv('DB_PORT'),
      'user' => self::stringEnv('DB_USER'),
      'password' => self::stringEnv('DB_PASSWORD'),
      'persistentConnections' => self::boolEnv('DB_PERSISTENT_CONNECTIONS')
    ];
  }

  public static function readEnvironment(): void {
    $config = [];

    $config['database'] = self::readDatabaseEnvironment();

    $config['password']['salt'] = self::stringEnv('PASSWORD_SALT');
    $config['password']['min_length'] = (int) self::stringEnv('PASSWORD_MIN_LENGTH');
    $config['password']['pattern'] = self::stringEnv('PASSWORD_PATTERN');
    $config['admin']['init_password'] = self::stringEnv('ADMIN_INIT_PASSWORD');
    $config['login']['requirePassword'] = self::boolEnv('REQUIRE_LOGIN_PASSWORD');

    if (self::boolEnv('BROADCASTER_ENABLED')) {
      $config['broadcaster']['url'] = 'http://broadcaster:3000';
    }

    if (self::boolEnv('FILE_SERVER_ENABLED')) {
      $config['fileServer']['url'] = 'http://file-server:8080/';
    }

    $config['cacheServer']['host'] = self::stringEnv('REDIS_HOST');
    $config['cacheServer']['port'] = (int) self::stringEnv('REDIS_PORT');
    $config['cacheServer']['password'] = self::stringEnv('REDIS_PASSWORD');
    $config['cacheServer']['includeFiles'] = self::boolEnv('REDIS_CACHE_FILES');

    $sessions = self::stringEnv('BRUTE_FORCE_PROTECTION');
    $config['bruteForceProtection']['sessions'] = $sessions;
    $serverKey = self::stringEnv('SERVER_KEY');
    $config['server']['key'] = $serverKey;
    $config['fileToken'] = self::readFileTokenEnvironment();

    $config['xmlSchema']['validation'] = self::boolEnv('XML_SCHEMA_VALIDATION', true);
    $config['xmlSchema']['cacheDir'] = ROOT_DIR . '/data/.schemas';

    $config['storage']['root'] = 'data';
    $config['storage']['driver'] = self::readStorageDriverEnvironment();
    $config['delivery']['method'] = self::readDeliveryMethodEnvironment($config['storage']['driver']);

    $config['debug']['allowTestMode'] = self::boolEnv('ALLOW_TEST_MODE');

    self::apply($config);
  }

  /** @return array{key: string, windowMinutes: int} the `fileToken` section */
  private static function readFileTokenEnvironment(): array {
    $key = self::stringEnv('FILE_TOKEN_KEY');
    if (strlen($key) < 16) {
      throw new Exception('`FILE_TOKEN_KEY` must be a random value of at least 16 characters, e.g. `openssl rand -hex 32`.');
    }
    $minutes = getEnv('FILE_TOKEN_WINDOW_MINUTES');
    $windowMinutes = ($minutes === false or $minutes === '') ? 360 : filter_var($minutes, FILTER_VALIDATE_INT);
    if ($windowMinutes === false or $windowMinutes < 1) {
      throw new Exception("`FILE_TOKEN_WINDOW_MINUTES` is not a positive number of minutes: `{$minutes}`.");
    }
    return ['key' => $key, 'windowMinutes' => $windowMinutes];
  }

  private static function readStorageDriverEnvironment(): StorageDriverConfig {
    $driver = getEnv('STORAGE_DRIVER') ?: 'filesystem';
    return match ($driver) {
      'filesystem' => new FilesystemDriverConfig(ROOT_DIR),
      's3' => new S3DriverConfig(
        self::stringEnv('S3_ENDPOINT') ?: null,
        self::stringEnv('S3_REGION'),
        self::stringEnv('S3_BUCKET'),
        self::stringEnv('S3_ACCESS_KEY'),
        self::stringEnv('S3_SECRET_KEY'),
        self::boolEnv('S3_USE_PATH_STYLE')
      ),
      default => throw new Exception("Unknown storage driver `$driver` in `STORAGE_DRIVER`: filesystem or s3.")
    };
  }

  /**
   * Chosen by the storage driver: files in S3 are delivered by presigned URLs, files on disk locally. A setting of its
   * own comes once a storage can be delivered in more than one way (e.g. through a CDN).
   */
  private static function readDeliveryMethodEnvironment(StorageDriverConfig $storageDriver): DeliveryMethodConfig {
    if (!$storageDriver instanceof S3DriverConfig) {
      return new LocalDeliveryConfig();
    }
    $interval = getEnv('S3_URL_RENEWAL_INTERVAL');
    $urlRenewalInterval = ($interval === false or $interval === '') ? 3600 : filter_var($interval, FILTER_VALIDATE_INT);
    if ($urlRenewalInterval === false) {
      throw new Exception("`S3_URL_RENEWAL_INTERVAL` is not a number of seconds: `$interval`.");
    }
    return new S3PresignDeliveryConfig($storageDriver, getEnv('S3_PUBLIC_ENDPOINT') ?: null, $urlRenewalInterval);
  }

  public static function version(): string {
    return self::packageJson()->version;
  }

  /** @return array{min: int, max: int} supported major versions */
  public static function veronaPlayerApiVersions(): array {
    return self::iqbVersionRange('verona-player-api-versions');
  }

  /** @return array{min: int, max: int} supported major versions */
  public static function veronaWidgetApiVersions(): array {
    return self::iqbVersionRange('verona-widget-api-versions');
  }

  /** @return array{min: int, max: int} supported major versions */
  public static function iqbStandardResponseTypes(): array {
    return self::iqbVersionRange('iqb-standard-response-type');
  }

  /** @return array<string, array{repo: string, min: int, max: int}> file type => schema repo and supported major versions */
  public static function xmlSchemaVersions(): array {
    self::$compatibility ??= JSON::decode(file_get_contents(ROOT_DIR . '/definitions/compatibility.json'), true);
    return self::$compatibility['xml-schema-versions'];
  }

  /** @return array{min: int, max: int} */
  private static function iqbVersionRange(string $key): array {
    $range = self::packageJson()->iqb->$key;
    return ['min' => $range->min, 'max' => $range->max];
  }

  private static function packageJson(): object {
    self::$packageJson ??= JSON::decode(file_get_contents(ROOT_DIR . '/package.json'));
    return self::$packageJson;
  }

  private static function boolEnv(string $name, bool $default = false): bool {
    $value = getEnv($name);
    if ($value === false or $value === '') {
      return $default;
    }
    return in_array(strtolower($value), ['on', 'true', 'yes', 1]);
  }

  private static function stringEnv(string $name): string {
    $value = getEnv($name);
    if ($value === false) {
      throw new Exception("Environment-variable missing: `$name`.");
    }
    return $value;
  }
}
