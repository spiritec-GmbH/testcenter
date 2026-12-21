<?php

declare(strict_types=1);

use DI\Container;
use Slim\Factory\AppFactory;

// local function to react correctly even if autoloader is broken
function fatalErrorHandler(Throwable $e): void {
  // this can only happen if slim itself or slim error handler fails or some class fails in constructor
  http_response_code(500);
  $id = uniqid('fatal-', true);
  header('Error-ID:' . $id);
  error_log("$id (500) at {$e->getFile()}:{$e->getLine()}");
  error_log($e->getMessage());
  $path = explode('/', $e->getFile());
  echo "Fatal error (500) at {$path[count($path)-2]}/{$path[count($path)-1]}:{$e->getLine()} : {$e->getMessage()}";
}


// TEMPORARY - load test measurement, never merge
require_once __DIR__ . '/src/helper/Perf.class.php';
Perf::start();

try {
  ini_set('display_errors', '0');
  ini_set('display_startup_errors', '0');
  register_shutdown_function(function() {
    $e = error_get_last();
    if(!is_null($e) and in_array($e['type'], [E_ERROR, E_COMPILE_ERROR, E_CORE_ERROR])) {
      fatalErrorHandler(new ErrorException($e['message'], 1, 1, $e['file'], $e['line']));
    }
  });

  define('ROOT_DIR', realpath(dirname(__FILE__) . '/../'));

  require_once "vendor/autoload.php";
  Perf::mark('autoload');

  SystemConfig::readEnvironment();
  Perf::mark('config');

  if (isset($_SERVER['HTTP_TESTMODE']) and SystemConfig::$debug_allowTestMode) {
    error_log("{$_SERVER['HTTP_TESTMODE']}: [{$_SERVER['REQUEST_METHOD']}] {$_SERVER['REQUEST_URI']}");
    TestEnvironment::setup($_SERVER['HTTP_TESTMODE'], $_SERVER['HTTP_TESTCLOCK'] ?? null);
  } else { // productive
    date_default_timezone_set(SystemConfig::$system_timezone); // just to be safe. TimeStamp-class should be used everywhere anyway
    DB::connect();
  }
  Perf::mark('dbconnect');

  $container = new Container();
  AppFactory::setContainer($container);
  $app = AppFactory::create();

  $app->addRoutingMiddleware();
  $app->add(new HandleCorsPreflight($app->getResponseFactory()));
  $errorMiddleware = $app->addErrorMiddleware(true, true, true);
  $errorHandler = new ErrorHandler();
  $errorMiddleware->setDefaultErrorHandler($errorHandler);

  $projectPath = Server::getProjectPath();
  if ($projectPath) {
    $app->setBasePath($projectPath);
  }

  include_once 'routes.php';
  Perf::mark('setup');

  $app->run();
  Perf::mark('run');

} catch (Throwable $e) {
  fatalErrorHandler($e);
}
