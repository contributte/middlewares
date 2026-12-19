<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Middlewares\MethodOverrideMiddleware;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tester\Assert;

require_once __DIR__ . '/../bootstrap.php';

Toolkit::test(function (): void {
	$middleware = new MethodOverrideMiddleware();

	$request = Psr7ServerRequestFactory::fromGlobal()
		->withMethod('POST')
		->withHeader(MethodOverrideMiddleware::OVERRIDE_HEADER, 'PUT');

	$middleware(
		$request,
		Psr7ResponseFactory::fromGlobal(),
		function (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface {
			Assert::equal('PUT', $req->getMethod());

			return $res;
		}
	);
});

Toolkit::test(function (): void {
	$middleware = new MethodOverrideMiddleware();

	$request = Psr7ServerRequestFactory::fromGlobal()
		->withMethod('POST')
		->withHeader(MethodOverrideMiddleware::OVERRIDE_HEADER, '');

	$middleware(
		$request,
		Psr7ResponseFactory::fromGlobal(),
		function (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface {
			Assert::equal('POST', $req->getMethod());

			return $res;
		}
	);
});

Toolkit::test(function (): void {
	$middleware = new MethodOverrideMiddleware();

	$request = Psr7ServerRequestFactory::fromGlobal()
		->withMethod('DELETE');

	$middleware(
		$request,
		Psr7ResponseFactory::fromGlobal(),
		function (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface {
			Assert::equal('DELETE', $req->getMethod());

			return $res;
		}
	);
});

// Method is overridden only for POST requests and is normalized to upper case
Toolkit::test(function (): void {
	$middleware = new MethodOverrideMiddleware();

	foreach (['GET' => 'GET', 'POST' => 'DELETE'] as $method => $expected) {
		$request = Psr7ServerRequestFactory::fromGlobal()
			->withMethod($method)
			->withHeader(MethodOverrideMiddleware::OVERRIDE_HEADER, 'delete');

		$middleware(
			$request,
			Psr7ResponseFactory::fromGlobal(),
			function (ServerRequestInterface $req, ResponseInterface $res) use ($expected): ResponseInterface {
				Assert::equal($expected, $req->getMethod());

				return $res;
			}
		);
	}
});

// Invalid method and methods which are not allowed are rejected with bad request
Toolkit::test(function (): void {
	$middleware = new MethodOverrideMiddleware();

	foreach (['GET POST', 'PUT,DELETE', 'PUT;', 'GET', 'HEAD', 'TRACE', 'CONNECT', 'OPTIONS', 'POST'] as $method) {
		$request = Psr7ServerRequestFactory::fromGlobal()
			->withMethod('POST')
			->withHeader(MethodOverrideMiddleware::OVERRIDE_HEADER, $method);

		$response = $middleware(
			$request,
			Psr7ResponseFactory::fromGlobal(),
			function (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface {
				Assert::fail('Next middleware should not be called');

				return $res;
			}
		);

		Assert::same(400, $response->getStatusCode());
	}
});

// Allowed methods are configurable
Toolkit::test(function (): void {
	$middleware = new MethodOverrideMiddleware(['put', 'propfind']);

	foreach (['PROPFIND' => 200, 'put' => 200, 'DELETE' => 400] as $method => $status) {
		$request = Psr7ServerRequestFactory::fromGlobal()
			->withMethod('POST')
			->withHeader(MethodOverrideMiddleware::OVERRIDE_HEADER, $method);

		$response = $middleware(
			$request,
			Psr7ResponseFactory::fromGlobal(),
			function (ServerRequestInterface $req, ResponseInterface $res) use ($method): ResponseInterface {
				Assert::same(strtoupper($method), $req->getMethod());

				return $res;
			}
		);

		Assert::same($status, $response->getStatusCode(), $method);
	}
});
