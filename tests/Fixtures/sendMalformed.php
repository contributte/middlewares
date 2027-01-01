<?php declare(strict_types = 1);

/**
 * Responds to a malformed request, used by HttpServer
 */

use Contributte\Middlewares\Application\MiddlewareApplication;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/../../vendor/autoload.php';

$app = new class (static fn (): ?ResponseInterface => null) extends MiddlewareApplication {

	protected function createInitialRequest(): ServerRequestInterface
	{
		throw new InvalidArgumentException('"a" is not valid header value.');
	}

	protected function createInitialResponse(): ResponseInterface
	{
		return parent::createInitialResponse()->withHeader('Location', '/help');
	}

};
$app->run();
