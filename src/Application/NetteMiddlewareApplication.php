<?php declare(strict_types = 1);

namespace Contributte\Middlewares\Application;

use Contributte\Psr7\Psr7Response;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class NetteMiddlewareApplication extends MiddlewareApplication
{

	private ?IRequest $httpRequest = null;

	private ?IResponse $httpResponse = null;

	/**
	 * Status code of the initial response copied from the Nette response
	 */
	private ?int $initialCode = null;

	/**
	 * Headers (with lowercase names) of the initial response copied from the Nette response
	 *
	 * @var array<string, string[]>
	 */
	private array $initialHeaders = [];

	public function setHttpRequest(IRequest $httpRequest): void
	{
		$this->httpRequest = $httpRequest;
	}

	public function setHttpResponse(IResponse $httpResponse): void
	{
		$this->httpResponse = $httpResponse;
	}

	#[Override]
	protected function createInitialRequest(): ServerRequestInterface
	{
		if ($this->httpRequest !== null) {
			return Psr7ServerRequestFactory::fromNette($this->httpRequest);
		}

		return Psr7ServerRequestFactory::fromGlobal();
	}

	#[Override]
	protected function createInitialResponse(): ResponseInterface
	{
		if ($this->httpResponse !== null) {
			$response = Psr7ResponseFactory::fromNette($this->httpResponse);
			$this->initialCode = $response->getStatusCode();
			$this->initialHeaders = array_change_key_case($response->getHeaders());

			return $response;
		}

		return Psr7ResponseFactory::fromGlobal();
	}

	/**
	 * Status code of the Nette response is used, if it has been changed there and not in the given response
	 */
	#[Override]
	protected function sendStatus(ResponseInterface $response): void
	{
		if ($this->httpResponse !== null && $response->getStatusCode() === $this->initialCode && $this->httpResponse->getCode() !== $this->initialCode) {
			$response = $response->withStatus($this->httpResponse->getCode());
		}

		parent::sendStatus($response);
	}

	/**
	 * Headers copied from the Nette response are already set there and may have been changed since then, so they are not sent again
	 */
	#[Override]
	protected function sendHeaders(ResponseInterface $response): void
	{
		foreach ($response->getHeaders() as $name => $values) {
			if ($values !== ($this->initialHeaders[strtolower($name)] ?? null)) {
				$this->sendHeader($name, $values);
			}
		}
	}

	#[Override]
	protected function finalize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		// Act only if it's our Psr7Response and only if there is a valid {Nette\Http, Nette\Application} Response
		if ($response instanceof Psr7Response && $response->hasHttpResponse() && $response->hasApplicationResponse()) {
			$response->send();

			return $response;
		}

		return parent::finalize($request, $response);
	}

}
