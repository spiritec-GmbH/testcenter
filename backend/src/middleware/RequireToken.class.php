<?php
/** @noinspection PhpUnhandledExceptionInspection */
declare(strict_types=1);
// TODO unit test

use Slim\Exception\HttpUnauthorizedException;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Http\ServerRequest as Request;
use Slim\Routing\RouteContext;

class RequireToken {
  protected array $requiredTypes = [];

  public function __construct(string ...$requiredTypes) {
    $this->requiredTypes = $requiredTypes;
  }

  function __invoke(Request $request, RequestHandler $handler) {
    if ($request->isOptions()) {
      return $handler->handle($request);
    }

    Perf::mark('routing');
    $tokenString = $this->getTokenFromHeader($request);
    $sessionDAO = new SessionDAO();
    $testId = self::getTestIdFromRoute($request);
    if ($testId === null) {
      $token = $sessionDAO->getToken($tokenString, $this->requiredTypes);
    } else {
      // read with the token, so IsTestOwner needs no query of its own
      ['token' => $token, 'ownsTest' => $ownsTest] = $sessionDAO->getTokenAndTestOwnership(
        $tokenString,
        $this->requiredTypes,
        $testId
      );
      $request = $request->withAttribute('ownsTest', $ownsTest);
    }
    $request = $request->withAttribute('AuthToken', $token);
    Perf::mark('token');
    return $handler->handle($request);
  }

  private static function getTestIdFromRoute(Request $request): ?int {
    $testId = RouteContext::fromRequest($request)->getRoute()?->getArgument('test_id');
    return ($testId !== null and ctype_digit($testId) and (int) $testId > 0) ? (int) $testId : null;
  }

  function getTokenFromHeader(Request $request): string {
    if (!$request->hasHeader('AuthToken')) {
      throw new HttpUnauthorizedException($request, 'Auth Header not sufficient: missing');
    }

    $authToken = $request->getHeaderLine('AuthToken');

    if (!$authToken) {
      throw new HttpUnauthorizedException($request, "Auth Header not sufficient: empty");
    }

    return $authToken;
  }
}
