<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Middlewares\Exception\InvalidStateException;
use Contributte\Middlewares\PresenterMiddleware;
use Contributte\Psr7\Psr7Response;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use Nette\Application\BadRequestException;
use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Application\Routers\RouteList;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tester\Assert;
use Tests\Fixtures\PresenterFactory;

require_once __DIR__ . '/../bootstrap.php';

function createMiddleware(string $presenter, ?string $errorPresenter): PresenterMiddleware
{
	$presenterFactory = new class ([
		'Homepage' => function (): TextResponse {
			Notes::add('Homepage');

			return new TextResponse('homepage');
		},
		'Broken' => function (): void {
			Notes::add('Broken');

			throw new RuntimeException('presenter failed');
		},
		'Forbidden' => function (): void {
			Notes::add('Forbidden');

			throw new BadRequestException('Access denied', 403);
		},
		'Error' => function (Request $request): TextResponse {
			Notes::add('Error: ' . $request->getParameter('exception')->getMessage());

			return new TextResponse('error');
		},
		'BrokenError' => function (): void {
			Notes::add('BrokenError');

			throw new RuntimeException('error presenter failed');
		},
	]) extends PresenterFactory {

		public function createPresenter(string $name): IPresenter
		{
			if (!in_array($name, ['Homepage', 'Broken', 'Forbidden', 'Error', 'BrokenError'], true)) {
				throw new InvalidPresenterException(sprintf('Cannot load presenter "%s"', $name));
			}

			return parent::createPresenter($name);
		}

	};

	$router = new RouteList();
	$router->addRoute('/', $presenter . ':run');

	$middleware = new PresenterMiddleware($presenterFactory, $router);

	if ($errorPresenter !== null) {
		$middleware->setErrorPresenter($errorPresenter);
	}

	return $middleware;
}

function process(PresenterMiddleware $middleware): Psr7Response
{
	$_SERVER['REQUEST_METHOD'] = 'FORWARD'; // @phpcs:ignore

	return $middleware(
		Psr7ServerRequestFactory::fromGlobal(),
		Psr7ResponseFactory::fromGlobal(),
		function (ServerRequestInterface $req, ResponseInterface $res): ResponseInterface {
			Notes::add('NEXT');

			return $res;
		}
	);
}

// Response of the presenter or the error presenter is passed to the next middleware
Toolkit::test(function (): void {
	$cases = [
		['Homepage', 'Error', 200, 'homepage', ['Homepage', 'NEXT']],
		['Homepage', 'BrokenError', 200, 'homepage', ['Homepage', 'NEXT']],
		['Homepage', null, 200, 'homepage', ['Homepage', 'NEXT']],
		['Broken', 'Error', 500, 'error', ['Broken', 'Error: presenter failed', 'NEXT']],
		['Forbidden', 'Error', 403, 'error', ['Forbidden', 'Error: Access denied', 'NEXT']],
		['Missing', 'Error', 404, 'error', ['Error: Cannot load presenter "Missing"', 'NEXT']],
	];

	foreach ($cases as [$presenter, $errorPresenter, $status, $source, $notes]) {
		$response = process(createMiddleware($presenter, $errorPresenter));
		$applicationResponse = $response->getApplicationResponse();

		Assert::same($status, $response->getStatusCode());
		Assert::type(TextResponse::class, $applicationResponse);
		Assert::same($source, $applicationResponse->getSource());
		Assert::same($notes, Notes::fetch());
	}
});

// Exceptions which are not handled by the error presenter are not swallowed and the next middleware is not called
Toolkit::test(function (): void {
	$cases = [
		['Broken', 'BrokenError', RuntimeException::class, 'error presenter failed', ['Broken', 'BrokenError']],
		['Missing', 'BrokenError', RuntimeException::class, 'error presenter failed', ['BrokenError']],
		['Broken', 'MissingError', InvalidPresenterException::class, 'Cannot load presenter "MissingError"', ['Broken']],
		['Missing', 'MissingError', InvalidPresenterException::class, 'Cannot load presenter "MissingError"', []],
		['Broken', null, RuntimeException::class, 'presenter failed', ['Broken']],
		['Missing', null, BadRequestException::class, 'Cannot load presenter "Missing"', []],
	];

	foreach ($cases as [$presenter, $errorPresenter, $class, $message, $notes]) {
		$middleware = createMiddleware($presenter, $errorPresenter);

		Assert::exception(static fn () => process($middleware), $class, $message);
		Assert::same($notes, Notes::fetch());
	}
});

// Error presenter is not used when catching of exceptions is disabled
Toolkit::test(function (): void {
	$middleware = createMiddleware('Broken', 'Error');
	$middleware->setCatchExceptions(false);

	Assert::exception(static fn () => process($middleware), RuntimeException::class, 'presenter failed');
	Assert::same(['Broken'], Notes::fetch());
});

// Presenter is available after it was created
Toolkit::test(function (): void {
	$middleware = createMiddleware('Homepage', null);

	Assert::exception(static fn () => $middleware->getPresenter(), InvalidStateException::class, 'Presenter has not been created yet.');

	process($middleware);
	Assert::type(IPresenter::class, $middleware->getPresenter());
	Notes::fetch();
});

// Presenter which cannot be found by its name is handled by the error presenter as well
Toolkit::test(function (): void {
	$presenterFactory = new class (['Error' => fn (): TextResponse => new TextResponse('error')]) extends PresenterFactory {

		public function getPresenterClass(string &$name): string // @phpcs:ignore
		{
			throw new InvalidPresenterException(sprintf('Cannot load presenter "%s"', $name));
		}

	};

	$router = new RouteList();
	$router->addRoute('/', 'Missing:run');

	$middleware = new PresenterMiddleware($presenterFactory, $router);
	$middleware->setErrorPresenter('Error');

	Assert::same(404, process($middleware)->getStatusCode());
	Assert::same(['NEXT'], Notes::fetch());
});
