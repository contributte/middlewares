<?php declare(strict_types = 1);

use Contributte\Middlewares\Application\MiddlewareApplication;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use GuzzleHttp\Psr7\PumpStream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

// Test invoking of callback
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response) {
		Notes::add('touched');

		return $response;
	};

	$app = new MiddlewareApplication($callback);
	$app->run();

	Assert::equal(['touched'], Notes::fetch());
});

// Response text
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response) {
		$response->getBody()->write('OK');

		return $response;
	};

	$app = new MiddlewareApplication($callback);
	ob_start();
	$app->run();
	Assert::equal('OK', ob_get_contents());
});

// Return invalid response
Toolkit::test(function (): void {
	Assert::throws(function (): void {
		$callback = fn (ServerRequestInterface $request, ResponseInterface $response) => null;

		$app = new MiddlewareApplication($callback);
		$app->run();
	}, RuntimeException::class);
});

// Finalize
Toolkit::test(function (): void {
	$callback = fn (ServerRequestInterface $request, ResponseInterface $response) => $response->withStatus(300);

	$app = new MiddlewareApplication($callback);
	$response = $app->run();

	Assert::type(ResponseInterface::class, $response);
	Assert::equal(300, $response->getStatusCode());
});

// Send headers
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response, callable $next) {
		$response = $next($request, $response);

		return $response->withHeader('X-Foo', 'bar');
	};

	$app = new MiddlewareApplication($callback);
	$response = $app->run();
	$headers = $response->getHeaders();
	Assert::equal(['X-Foo' => ['bar']], $headers);
});

// Throws exception
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): void {
		throw new RuntimeException('Oh mama');
	};

	$app = new MiddlewareApplication($callback);
	$app->addListener($app::LISTENER_ERROR, function (MiddlewareApplication $app, Throwable $e, ServerRequestInterface $req, ResponseInterface $res): void {
		Notes::add('CALLED');
	});

	Assert::throws(function () use ($app): void {
		$app->run();
	}, RuntimeException::class, 'Oh mama');
	Assert::equal(['CALLED'], Notes::fetch());
});

// Throws exception and catch
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): void {
		throw new RuntimeException('Oh mama');
	};

	$app = new MiddlewareApplication($callback);
	$app->setCatchExceptions(true);
	$app->addListener($app::LISTENER_ERROR, function (MiddlewareApplication $app, Throwable $e, ServerRequestInterface $req, ResponseInterface $res): void {
		Notes::add('CALLED');
	});

	$response = $app->run();
	Assert::same(500, $response->getStatusCode());
	Assert::equal(['CALLED'], Notes::fetch());
});

// Throws exception and handle in onError
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): void {
		throw new RuntimeException('Oh mama');
	};

	$app = new MiddlewareApplication($callback);
	$app->addListener($app::LISTENER_ERROR, function (MiddlewareApplication $app, Throwable $e, ServerRequestInterface $req, ResponseInterface $res): ResponseInterface {
		Notes::add('CALLED');

		$res->getBody()->write('OK');

		return $res;
	});

	$res = $app->run();
	$res->getBody()->rewind();

	Assert::equal('OK', $res->getBody()->getContents());
	Assert::equal(['CALLED'], Notes::fetch());
});

// Dispatching events
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
		$response->getBody()->write('OK');

		return $response;
	};

	$app = new MiddlewareApplication($callback);
	$app->addListener($app::LISTENER_STARTUP, function (MiddlewareApplication $app): void {
		Notes::add('STARTUP');
	});
	$app->addListener($app::LISTENER_REQUEST, function (MiddlewareApplication $app, ServerRequestInterface $req, ResponseInterface $res): void {
		Notes::add('REQUEST');
	});
	$app->addListener($app::LISTENER_RESPONSE, function (MiddlewareApplication $app, ServerRequestInterface $req, ResponseInterface $res): void {
		Notes::add('RESPONSE');
	});

	Assert::equal('OK', (string) $app->run()->getBody());
	Assert::equal(['STARTUP', 'REQUEST', 'RESPONSE'], Notes::fetch());
});

// Dispatching events with return value as parameter
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
		$response->getBody()->write('OK');

		return $response;
	};

	$app = new MiddlewareApplication($callback);
	$app->addListener($app::LISTENER_STARTUP, function (MiddlewareApplication $app): string {
		Notes::add('STARTUP1');

		return '1';
	});
	$app->addListener($app::LISTENER_STARTUP, function (MiddlewareApplication $app, $prev): string {
		Notes::add('STARTUP2');
		Notes::add($prev);

		return '2';
	});
	$app->addListener($app::LISTENER_STARTUP, function (MiddlewareApplication $app, $prev): void {
		Notes::add('STARTUP3');
		Notes::add($prev);
	});

	Assert::equal('OK', (string) $app->run()->getBody());
	Assert::equal(['STARTUP1', 'STARTUP2', '1', 'STARTUP3', '2'], Notes::fetch());
});

// Malformed request is rejected with bad request response without invoking the chain
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
		Notes::add('touched');

		return $response;
	};

	$app = new class ($callback) extends MiddlewareApplication {

		protected function createInitialRequest(): ServerRequestInterface
		{
			throw new InvalidArgumentException('"a" is not valid header value.');
		}

	};
	ob_start();
	$response = $app->run();
	$output = ob_get_clean();

	Assert::same(400, $response->getStatusCode());
	Assert::same('', $output);
	Assert::equal([], Notes::fetch());
});

// Only new values are appended, the same cookie is sent as many times as it is set
Toolkit::test(function (): void {
	$callback = fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response
		->withHeader('Vary', ['Accept', 'Origin'])
		->withHeader('Content-Type', 'application/json')
		->withHeader('Set-Cookie', ['sid=abc', 'sid=abc']);

	$app = new class ($callback) extends MiddlewareApplication {

		/** @var list<array{string, bool}> */
		public array $sent = [];

		/**
		 * @return list<string>
		 */
		protected function getSentHeaders(): array
		{
			return ['vary: Origin', 'Set-Cookie: sid=abc'];
		}

		protected function sendRawHeader(string $header, bool $replace): void
		{
			$this->sent[] = [$header, $replace];
		}

	};
	$app->run();

	Assert::same([
		['Vary: Accept', false],
		['Content-Type: application/json', true],
		['Set-Cookie: sid=abc', false],
	], $app->sent);
});

// Sent headers are compared by name regardless of case, only values which have not been sent yet are appended
Toolkit::test(function (): void {
	$cases = [
		[['x-app: a', 'X-App: b'], ['a', 'b'], []],
		[['X-App: a', 'X-App: b'], ['b', 'a'], []],
		// Nette returns only the last value of a header, the others must not be lost
		[['X-App: a', 'X-App: b'], ['b'], []],
		[['X-App: a'], ['b'], [['X-App: b', false]]],
		[['X-App: a'], ['a', 'a'], [['X-App: a', false]]],
		[['X-App: a'], ['a', 'b'], [['X-App: b', false]]],
		[['X-App: http://a:80/'], ['http://a:80/'], []],
		[['X-App:'], [''], []],
		[['X-App-Name: a'], ['a'], [['X-App: a', false]]],
	];

	foreach ($cases as [$sentHeaders, $values, $expected]) {
		$app = new class ($sentHeaders, fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withHeader('X-App', $values)) extends MiddlewareApplication {

			/** @var list<array{string, bool}> */
			public array $sent = [];

			/**
			 * @param list<string> $sentHeaders
			 */
			public function __construct(
				private readonly array $sentHeaders,
				callable $chain,
			)
			{
				parent::__construct($chain);
			}

			/**
			 * @return list<string>
			 */
			protected function getSentHeaders(): array
			{
				return $this->sentHeaders;
			}

			protected function sendRawHeader(string $header, bool $replace): void
			{
				$this->sent[] = [$header, $replace];
			}

		};
		$app->run();

		Assert::same($expected, $app->sent);
	}
});

// Already sent headers are not sent again, new values are appended or replace the sent one of headers with a single value
Toolkit::test(function (): void {
	$callback = fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response
		->withHeader('X-Frame-Options', 'SAMEORIGIN')
		->withHeader('Access-Control-Allow-Origin', 'https://example.org')
		->withHeader('Cache-Control', 'no-store')
		->withHeader('Set-Cookie', ['sid=abc', 'lang=cs'])
		->withHeader('X-App', ['a', 'b'])
		->withHeader('Vary', 'Origin')
		->withHeader('Content-Type', ['text/plain', 'application/json']);

	$app = new class ($callback) extends MiddlewareApplication {

		/** @var list<array{string, bool}> */
		public array $sent = [];

		/**
		 * @return list<string>
		 */
		protected function getSentHeaders(): array
		{
			return [
				'X-Frame-Options: SAMEORIGIN',
				'Access-Control-Allow-Origin: https://example.org',
				'Cache-Control: no-cache',
				'Set-Cookie: sid=abc',
				'Vary: Cookie',
			];
		}

		protected function sendRawHeader(string $header, bool $replace): void
		{
			$this->sent[] = [$header, $replace];
		}

	};
	$app->run();

	Assert::same([
		['Cache-Control: no-store', true],
		['Set-Cookie: lang=cs', false],
		['X-App: a', false],
		['X-App: b', false],
		['Vary: Origin', false],
		['Content-Type: text/plain', true],
		['Content-Type: application/json', true],
	], $app->sent);
});

// Return value of listener is passed to next listener
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): void {
		throw new RuntimeException('Oh mama');
	};

	$app = new MiddlewareApplication($callback);
	$app->addListener($app::LISTENER_ERROR, fn (MiddlewareApplication $app, Throwable $e, ServerRequestInterface $req, ResponseInterface $res): ResponseInterface => $res->withStatus(503));
	$app->addListener($app::LISTENER_ERROR, function (MiddlewareApplication $app, Throwable $e, ServerRequestInterface $req, ResponseInterface $res, ResponseInterface $previous): ResponseInterface {
		Notes::add((string) $previous->getStatusCode());

		return $previous;
	});

	Assert::same(503, $app->run()->getStatusCode());
	Assert::equal(['503'], Notes::fetch());
});

// Return value of listener is passed as is, only null is omitted and values of array are passed separately
Toolkit::test(function (): void {
	foreach ([[null, []], [false, [false]], [0, [0]], ['', ['']], [[], []], [['foo' => 'bar'], ['bar']], [[1, 2], [1, 2]]] as [$result, $expected]) {
		$app = new MiddlewareApplication(function (ServerRequestInterface $request, ResponseInterface $response): void {
			throw new RuntimeException('Oh mama');
		});
		$app->addListener($app::LISTENER_ERROR, fn (): mixed => $result);
		$app->addListener($app::LISTENER_ERROR, function (MiddlewareApplication $app, Throwable $e, ServerRequestInterface $req, ResponseInterface $res, mixed ...$previous): ResponseInterface {
			Notes::add((string) json_encode($previous));

			return $res;
		});
		$app->run();

		Assert::same([json_encode($expected)], Notes::fetch());
	}
});

// Non-seekable body is sent from its current position
Toolkit::test(function (): void {
	$callback = fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withBody(new PumpStream(function (): string|false {
		static $chunks = ['foo', 'bar'];

		return array_shift($chunks) ?? false;
	}));

	$app = new class ($callback) extends MiddlewareApplication {

		protected function sendRawHeader(string $header, bool $replace): void
		{
			// Headers are not sent in CLI
		}

		/**
		 * @return list<string>
		 */
		protected function getSentHeaders(): array
		{
			return [];
		}

	};

	ob_start();
	$app->run();
	Assert::same('foobar', ob_get_clean());
});
