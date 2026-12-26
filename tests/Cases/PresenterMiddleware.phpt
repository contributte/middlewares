<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Middlewares\PresenterMiddleware;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use Exception;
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

// Request without matching route is rejected with 404 and rendered by error presenter
Toolkit::test(function (): void {
	$presenterFactory = new PresenterFactory([
		'Test/Fixtures/ErrorHandling' => function () {
			Notes::add('ERROR_HANDLED');

			return new JsonResponse(['status' => 404]);
		},
	]);

	$router = new RouteList();
	$router->addRoute('/foo', 'Tests/Fixtures/Foo:run');

	$_SERVER['REQUEST_METHOD'] = 'GET'; // @phpcs:ignore
	$_SERVER['REQUEST_URI'] = '/not-found'; // @phpcs:ignore
	$request = Psr7ServerRequestFactory::fromGlobal();

	$middleware = new PresenterMiddleware($presenterFactory, $router);
	$middleware->setErrorPresenter('Test/Fixtures/ErrorHandling');

	$response = $middleware($request, Psr7ResponseFactory::fromGlobal(), fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res);

	Assert::same(404, $response->getStatusCode());
	Assert::equal(['ERROR_HANDLED'], Notes::fetch());

	// Middleware handles next request from scratch
	$middleware($request, Psr7ResponseFactory::fromGlobal(), fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res);
	Assert::count(1, $middleware->getRequests());
	unset($_SERVER['REQUEST_URI']); // @phpcs:ignore
});
