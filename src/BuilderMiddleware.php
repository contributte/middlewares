<?php declare(strict_types = 1);

namespace Contributte\Middlewares;

use ArrayObject;
use Contributte\Middlewares\Exception\InvalidStateException;
use Contributte\Middlewares\Utils\ChainBuilder;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class BuilderMiddleware implements IMiddleware
{

	private readonly ChainBuilder $builder;

	/**
	 * Creates middleware
	 */
	public function __construct()
	{
		$this->builder = new ChainBuilder();
	}

	public function add(callable $middleware): void
	{
		$this->builder->add($middleware);
	}

	/**
	 * @param (callable(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface)|null $leaf called at the end of the chain
	 */
	protected function create(?callable $leaf = null): callable
	{
		return $this->builder->create($leaf);
	}

	/**
	 * @param callable(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface $next
	 */
	#[Override]
	public function __invoke(ServerRequestInterface $psr7Request, ResponseInterface $psr7Response, callable $next): ResponseInterface
	{
		// Request, which passed through whole inner chain (missing, if any inner middleware returned response without calling next)
		/** @var ArrayObject<string, ServerRequestInterface> $passed */
		$passed = new ArrayObject();

		// Create chain of middlewares
		$chain = $this->create(static function (ServerRequestInterface $request, ResponseInterface $response) use ($passed): ResponseInterface {
			$passed['request'] = $request;

			return $response;
		});

		// Process inner chain of middlewares
		$psr7Response = $chain($psr7Request, $psr7Response);

		if (!($psr7Response instanceof ResponseInterface)) {
			throw new InvalidStateException(sprintf('Inner middleware chain must return %s.', ResponseInterface::class));
		}

		// Inner middleware ended processing (e.g. authentication failed)
		$passedRequest = $passed['request'] ?? null;

		if ($passedRequest === null) {
			return $psr7Response;
		}

		// Pass to next middleware
		return $next($passedRequest, $psr7Response);
	}

}
