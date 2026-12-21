<?php
/**
 * Compiles the framework and the backend's own classes into the opcache once, when the server starts (opcache.preload
 * in config/preload.ini). Requests then find these classes already declared and load no file for them. Loading a file
 * costs more than it seems: open_basedir resolves its path on every include.
 *
 * Only the prod image enables this: preloaded code stays in memory until the server restarts, so changes to the
 * mounted sources of the dev stack would not apply.
 */
declare(strict_types=1);

// the source folders of the packages every request uses; the others (S3 client, PDF, captcha) serve single endpoints.
// Classes of src/ that build on those (FixedDate*S3*) cannot be linked here and load as usual on use.
const PRELOAD_DIRS = [
  __DIR__ . '/src',
  __DIR__ . '/vendor/slim/slim/Slim',
  __DIR__ . '/vendor/slim/psr7/src',
  __DIR__ . '/vendor/slim/http/src',
  __DIR__ . '/vendor/php-di/php-di/src',
  __DIR__ . '/vendor/php-di/invoker/src',
  __DIR__ . '/vendor/php-di/phpdoc-reader/src',
  __DIR__ . '/vendor/laravel/serializable-closure/src',
  __DIR__ . '/vendor/nikic/fast-route/src',
  __DIR__ . '/vendor/psr/container/src',
  __DIR__ . '/vendor/psr/http-factory/src',
  __DIR__ . '/vendor/psr/http-message/src',
  __DIR__ . '/vendor/psr/http-server-handler/src',
  __DIR__ . '/vendor/psr/http-server-middleware/src',
  __DIR__ . '/vendor/psr/log/src',
  __DIR__ . '/vendor/fig/http-message-util/src'
];

foreach (PRELOAD_DIRS as $dir) {
  $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
  foreach ($files as $file) {
    if ($file->getExtension() === 'php') {
      // compiles without running the file; opcache links the classes once all files are compiled
      opcache_compile_file($file->getPathname());
    }
  }
}
