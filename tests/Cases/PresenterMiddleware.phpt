<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Middlewares\PresenterMiddleware;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use Exception;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Routers\RouteList;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tester\Assert;
use Tests\Fixtures\PresenterFactory;

require_once __DIR__ . '/../bootstrap.php';

Toolkit::test(function (): void {
	$presenterFactory = new PresenterFactory([
		'Tests/Fixtures/Exception' => function (): void {
			Notes::add('CALLED');

			throw new Exception('simulated exception');
		},
		'Test/Fixtures/ErrorHandling' => function () {
			Notes::add('ERROR_HANDLED');

			return new JsonResponse(['status' => 500]);
		},
	]);

	$router = new RouteList();
	$router->addRoute('/', 'Tests/Fixtures/Exception:run');

	$_SERVER['REQUEST_METHOD'] = 'FORWARD'; // @phpcs:ignore
	$request = Psr7ServerRequestFactory::fromGlobal();

	$middleware = new PresenterMiddleware($presenterFactory, $router);
	$middleware->setErrorPresenter('Test/Fixtures/ErrorHandling');

	Assert::noError(
		function () use ($middleware, $request): void {
			$middleware(
				$request,
				Psr7ResponseFactory::fromGlobal(),
				fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res
			);
		}
	);

	Assert::equal(['CALLED', 'ERROR_HANDLED'], Notes::fetch());
});

// Direct request to a presenter is processed
Toolkit::test(function (): void {
	$presenterFactory = new PresenterFactory([
		'Tests/Fixtures/Ok' => function () {
			Notes::add('CALLED');

			return new JsonResponse(['status' => 200]);
		},
	]);

	$router = new RouteList();
	$router->addRoute('/', 'Tests/Fixtures/Ok:run');

	$_SERVER['REQUEST_METHOD'] = 'GET'; // @phpcs:ignore
	$middleware = new PresenterMiddleware($presenterFactory, $router);
	$middleware->setCatchExceptions(false);
	$middleware(
		Psr7ServerRequestFactory::fromGlobal(),
		Psr7ResponseFactory::fromGlobal(),
		fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res
	);

	Assert::equal(['CALLED'], Notes::fetch());
});

// Direct request to the error presenter is rejected
Toolkit::test(function (): void {
	$presenterFactory = new PresenterFactory([
		'Test/Fixtures/ErrorHandling' => function () {
			Notes::add('ERROR_HANDLED');

			return new JsonResponse(['status' => 500]);
		},
	]);

	$router = new RouteList();
	$router->addRoute('/', 'Test/Fixtures/ErrorHandling:run');

	$_SERVER['REQUEST_METHOD'] = 'GET'; // @phpcs:ignore
	$middleware = new PresenterMiddleware($presenterFactory, $router);
	$middleware->setErrorPresenter('Test/Fixtures/ErrorHandling');
	$middleware->setCatchExceptions(false);

	Assert::exception(fn () => $middleware(
		Psr7ServerRequestFactory::fromGlobal(),
		Psr7ResponseFactory::fromGlobal(),
		fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res
	), BadRequestException::class, 'Invalid request. Presenter is not achievable.');
	Assert::equal([], Notes::fetch());
});

// Name of the error presenter is compared case-insensitively, similar names are allowed
Toolkit::test(function (): void {
	$presenter = fn () => new JsonResponse(['status' => 200]);
	$router = new RouteList();
	$router->addRoute('/', 'error:run');

	$_SERVER['REQUEST_METHOD'] = 'GET'; // @phpcs:ignore
	$process = fn (string $errorPresenter): ResponseInterface => (function () use ($presenter, $router, $errorPresenter): ResponseInterface {
		$middleware = new PresenterMiddleware(new PresenterFactory(['error' => $presenter]), $router);
		$middleware->setErrorPresenter($errorPresenter);
		$middleware->setCatchExceptions(false);

		return $middleware(
			Psr7ServerRequestFactory::fromGlobal(),
			Psr7ResponseFactory::fromGlobal(),
			fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res
		);
	})();

	Assert::exception(fn () => $process('Error'), BadRequestException::class, 'Invalid request. Presenter is not achievable.');
	Assert::same(200, $process('Error4xx')->getStatusCode());
	Assert::same(200, $process('Admin:Error')->getStatusCode());
});
