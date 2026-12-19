<?php declare(strict_types = 1);

use Contributte\Middlewares\Application\AbstractApplication;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

// Malformed request is rethrown by default without invoking the chain
Toolkit::test(function (): void {
	$callback = function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
		Notes::add('touched');

		return $response;
	};

	$app = new class ($callback) extends AbstractApplication {

		protected function createInitialRequest(): ServerRequestInterface
		{
			throw new InvalidArgumentException('"a" is not valid header value.');
		}

		protected function createInitialResponse(): ResponseInterface
		{
			return Psr7ResponseFactory::fromGlobal();
		}

		protected function finalize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
		{
			return $response;
		}

	};

	Assert::exception(fn () => $app->run(), InvalidArgumentException::class, '"a" is not valid header value.');
	Assert::equal([], Notes::fetch());
});
