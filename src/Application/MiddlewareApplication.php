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

	// Headers with a single value, a new value replaces the sent one
	private const array REPLACED_HEADERS = [
		'access-control-allow-origin',
		'cache-control',
		'content-disposition',
		'content-encoding',
		'content-length',
		'etag',
		'expires',
		'last-modified',
		'location',
		'pragma',
		'referrer-policy',
		'server',
		'strict-transport-security',
		'x-content-type-options',
		'x-frame-options',
		'x-powered-by',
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

		$this->sendStatus($response);
		$this->sendHeaders($response);
		$this->sendBody($response);

		return $response;
	}

	#[Override]
	protected function finalize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$this->sendStatus($response);
		$this->sendHeaders($response);
		$this->sendBody($response);

		return $response;
	}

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
	 * Send header, which may have been already sent (e.g. by Nette before the response was created from the sent headers)
	 *
	 * Already sent values are not sent again. New values are appended, because replacing would drop values set elsewhere
	 * (e.g. Set-Cookie, Vary or Content-Security-Policy), only headers with a single value are replaced.
	 *
	 * @param string[] $values
	 */
	protected function sendHeader(string $name, array $values): void
	{
		$name = str_replace('-', ' ', $name);
		$name = ucwords($name);
		$name = str_replace(' ', '-', $name);
		$lowerName = strtolower($name);

		if (in_array($lowerName, self::UNIQUE_HEADERS, true)) {
			foreach ($values as $value) {
				$this->sendRawHeader(sprintf('%s: %s', $name, $value), true);
			}

			return;
		}

		$sentValues = $this->getSentHeaderValues($name);
		$replace = $sentValues !== [] && in_array($lowerName, self::REPLACED_HEADERS, true);
		$newValues = [];

		foreach ($values as $value) {
			$sentIndex = array_search($value, $sentValues, true);

			if ($sentIndex !== false) {
				unset($sentValues[$sentIndex]);
			} else {
				$newValues[] = $value;
			}
		}

		if ($newValues === []) {
			return;
		}

		// The first value replaces the sent ones, the others are appended
		foreach ($replace ? $values : $newValues as $value) {
			$this->sendRawHeader(sprintf('%s: %s', $name, $value), $replace);
			$replace = false;
		}
	}

	protected function sendRawHeader(string $header, bool $replace): void
	{
		header($header, $replace);
	}

	/**
	 * @return list<string>
	 */
	protected function getSentHeaders(): array
	{
		return headers_list();
	}

	protected function sendBody(ResponseInterface $response): void
	{
		$stream = $response->getBody();

		// Non-seekable stream (e.g. generated content) is sent from its current position
		if ($stream->isSeekable()) {
			$stream->rewind();
		}

		while (!$stream->eof()) {
			echo $stream->read(8192);
		}
	}

	/**
	 * @return list<string>
	 */
	private function getSentHeaderValues(string $name): array
	{
		$values = [];
		foreach ($this->getSentHeaders() as $header) {
			$parts = explode(':', $header, 2);
			if (count($parts) === 2 && strcasecmp(trim($parts[0]), $name) === 0) {
				$values[] = trim($parts[1]);
			}
		}

		return $values;
	}

}
