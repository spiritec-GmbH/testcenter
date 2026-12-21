<?php
/** @noinspection PhpUnhandledExceptionInspection */
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpForbiddenException;
use Slim\Exception\HttpInternalServerErrorException;
use Slim\Http\ServerRequest as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Routing\RouteContext;

class IsTestOwner {

  function __invoke(Request $request, RequestHandler $handler): ResponseInterface {
    $routeContext = RouteContext::fromRequest($request);
    $route = $routeContext->getRoute();
    $params = $route->getArguments();

    if (!isset($params['test_id']) or !ctype_digit($params['test_id']) or (int) $params['test_id'] < 1) {
      throw new HttpBadRequestException($request, "No valid test-Id: {$params['test_id']}");
    }

    // RequireToken reads it together with the token
    $ownsTest = $request->getAttribute('ownsTest');
    if (!is_bool($ownsTest)) {
      throw new HttpInternalServerErrorException($request, 'Ownership of the test not read: RequireToken missing.');
    }

    if (!$ownsTest) {
      throw new HttpForbiddenException($request, "Access to test {$params['test_id']} is not provided.");
    }

    Perf::mark('owner');
    return $handler->handle($request);
  }
}
