<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Middlewares\Exception\InvalidStateException;
use Contributte\Middlewares\PresenterMiddleware;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use Exception;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenter;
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
	Assert::equal(['ERROR_HANDLED'], Notes::fetch());
	unset($_SERVER['REQUEST_URI']); // @phpcs:ignore
});

// Presenter is available only after it was created for the current request
Toolkit::test(function (): void {
	$router = new RouteList();
	$router->addRoute('/foo', 'Tests/Fixtures/Foo:run');

	$middleware = new PresenterMiddleware(new PresenterFactory([
		'Tests/Fixtures/Foo' => fn () => new JsonResponse(['status' => 200]),
	]), $router);
	$process = function (string $uri) use ($middleware): void {
		$_SERVER['REQUEST_METHOD'] = 'FORWARD'; // @phpcs:ignore
		$_SERVER['REQUEST_URI'] = $uri; // @phpcs:ignore

		try {
			$middleware(Psr7ServerRequestFactory::fromGlobal(), Psr7ResponseFactory::fromGlobal(), fn (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res);
		} finally {
			unset($_SERVER['REQUEST_URI']); // @phpcs:ignore
		}
	};

	Assert::exception(fn () => $middleware->getPresenter(), InvalidStateException::class, 'Presenter has not been created yet.');

	$process('/foo');
	Assert::type(IPresenter::class, $middleware->getPresenter());

	// Presenter of the previous request is not kept
	Assert::exception(fn () => $process('/not-found'), BadRequestException::class, 'No route for HTTP request.');
	Assert::exception(fn () => $middleware->getPresenter(), InvalidStateException::class, 'Presenter has not been created yet.');
});
