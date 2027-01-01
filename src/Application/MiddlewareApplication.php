<?php declare(strict_types = 1);

namespace Contributte\Middlewares\Application;

use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

class MiddlewareApplication extends AbstractApplication
{

	private const array UNIQUE_HEADERS = [
		'content-type',
	];

	#[Override]
	protected function createInitialRequest(): ServerRequestInterface
	{
		return Psr7ServerRequestFactory::fromGlobal();
	}

	#[Override]
	protected function createInitialResponse(): ResponseInterface
	{
		return Psr7ResponseFactory::fromGlobal();
	}

	/**
	 * Send error response without dispatching the request (e.g. 400 Bad Request to malformed HTTP request)
	 */
	#[Override]
	protected function catch(Throwable $exception, int $code = 400): ResponseInterface
	{
		$response = $this->createInitialResponse()->withStatus($code);

		$this->sendHeaders($response);
		$this->sendStatus($response);
		$this->sendBody($response);

		return $response;
	}

	#[Override]
	protected function finalize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$this->sendHeaders($response);
		$this->sendStatus($response);
		$this->sendBody($response);

		return $response;
	}

	/**
	 * Status must be sent after headers, PHP changes it when some of them are sent (e.g. Location or WWW-Authenticate)
	 */
	protected function sendStatus(ResponseInterface $response): void
	{
		$version = $response->getProtocolVersion();
		$status = $response->getStatusCode();
		$phrase = $response->getReasonPhrase();
		header(sprintf('HTTP/%s %s %s', $version, $status, $phrase));
	}

	protected function sendHeaders(ResponseInterface $response): void
	{
		foreach ($response->getHeaders() as $name => $values) {
			$this->sendHeader($name, $values);
		}
	}

	/**
	 * @param string[] $values
	 */
	protected function sendHeader(string $name, array $values): void
	{
		$name = str_replace('-', ' ', $name);
		$name = ucwords($name);
		$name = str_replace(' ', '-', $name);
		$replace = in_array(strtolower($name), self::UNIQUE_HEADERS, true);
		foreach ($values as $value) {
			header(sprintf('%s: %s', $name, $value), $replace);
		}
	}

	protected function sendBody(ResponseInterface $response): void
	{
		$stream = $response->getBody();
		$stream->rewind();
		while (!$stream->eof()) {
			echo $stream->read(8192);
		}
	}

}
