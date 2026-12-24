<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\CallableResolver;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpForbiddenException;
use Slim\Exception\HttpInternalServerErrorException;
use Slim\Http\ServerRequest;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Routing\Route;
use Slim\Routing\RouteContext;
use Slim\Routing\RoutingResults;

class IsTestOwnerTest extends TestCase {
  private function request(string $testId, ?bool $ownsTest): ServerRequest {
    $route = new Route(['GET'], '/test/{test_id}', static fn() => null, new ResponseFactory(), new CallableResolver());
    $route->setArgument('test_id', $testId);

    $request = (new ServerRequest((new ServerRequestFactory())->createServerRequest(
      'GET',
      "https://testcenter.example/test/{$testId}"
    )))
      ->withAttribute(RouteContext::ROUTE, $route)
      ->withAttribute(RouteContext::ROUTE_PARSER, $this->createStub(RouteParserInterface::class))
      ->withAttribute(RouteContext::ROUTING_RESULTS, $this->createStub(RoutingResults::class));

    return $ownsTest === null ? $request : $request->withAttribute('ownsTest', $ownsTest);
  }

  private function handler(): RequestHandlerInterface {
    return new class implements RequestHandlerInterface {
      public bool $wasCalled = false;

      public function handle(ServerRequestInterface $request): ResponseInterface {
        $this->wasCalled = true;
        return (new ResponseFactory())->createResponse(200);
      }
    };
  }

  public function test_passesOwner() {
    $handler = $this->handler();
    $response = (new IsTestOwner())($this->request('1', true), $handler);

    static::assertTrue($handler->wasCalled);
    static::assertSame(200, $response->getStatusCode());
  }

  public function test_rejectsOthers() {
    $handler = $this->handler();
    $this->expectException(HttpForbiddenException::class);
    try {
      (new IsTestOwner())($this->request('1', false), $handler);
    } finally {
      static::assertFalse($handler->wasCalled);
    }
  }

  public function test_rejectsInvalidTestIds() {
    foreach (['0', 'abc', '12abc', '-1'] as $testId) {
      $handler = $this->handler();
      try {
        (new IsTestOwner())($this->request($testId, null), $handler);
        static::fail("`{$testId}` was let through");
      } catch (HttpBadRequestException) {
        static::assertFalse($handler->wasCalled, $testId);
      }
    }
  }

  public function test_failsWithoutOwnershipFromRequireToken() {
    $this->expectException(HttpInternalServerErrorException::class);
    (new IsTestOwner())($this->request('1', null), $this->handler());
  }
}
