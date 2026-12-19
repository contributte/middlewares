<?php declare(strict_types = 1);

namespace Contributte\Middlewares\Application;

use Contributte\Middlewares\Exception\InvalidStateException;
use Contributte\Middlewares\IMiddleware;
use InvalidArgumentException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

abstract class AbstractApplication implements IApplication
{

	public const string LISTENER_STARTUP = 'startup';
	public const string LISTENER_REQUEST = 'request';
	public const string LISTENER_ERROR = 'error';
	public const string LISTENER_RESPONSE = 'response';

	/** @var callable|IMiddleware */
	private $chain;

	private bool $catchExceptions = false;

	/** @var callable[][] */
	private array $listeners = [
		self::LISTENER_STARTUP => [],
		self::LISTENER_REQUEST => [],
		self::LISTENER_ERROR => [],
		self::LISTENER_RESPONSE => [],
	];

	public function __construct(callable|IMiddleware $chain)
	{
		$this->chain = $chain;
	}

	public function setCatchExceptions(bool $catch = true): void
	{
		$this->catchExceptions = $catch;
	}

	/**
	 * Dispatch application in middleware cycle!
	 */
	#[Override]
	public function run(): ResponseInterface
	{
		try {
			// Create initial request (PSR7!)
			$request = $this->createInitialRequest();
		} catch (InvalidArgumentException $e) {
			// Malformed HTTP request (e.g. invalid header name or value) cannot be represented as PSR7 request
			return $this->catch($e);
		}

		return $this->runWith($request);
	}

	/**
	 * Dispatch application in middleware cycle!
	 */
	#[Override]
	public function runWith(ServerRequestInterface $request): ResponseInterface
	{
		// Trigger event!
		$this->dispatch($this->listeners[self::LISTENER_STARTUP], [$this]);

		// Create initial response (PSR7!)
		$response = $this->createInitialResponse();

		try {
			// Trigger event!
			$this->dispatch($this->listeners[self::LISTENER_REQUEST], [$this, $request, $response]);

			// Right to the cycle
			$response = call_user_func(
				$this->chain,
				$request,
				$response,
				fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response
			);

			// Response validation check
			if (!isset($response)) {
				throw new RuntimeException('Final response cannot be NULL or unset');
			}
		} catch (Throwable $e) {
			// Trigger event! In case of manual handling error, returned object is passed.
			$res = $this->dispatch($this->listeners[self::LISTENER_ERROR], [$this, $e, $request, $response]);
			if ($res instanceof ResponseInterface) {
				return $res;
			}

			// Throw exception again if it's not caught
			if ($this->catchExceptions !== true) {
				throw $e;
			}

			// The response from the chain is not available, respond with an internal server error
			$response = $this->createInitialResponse()->withStatus(500);
		}

		// Trigger event! In case of manual finalizing, returned object is passed.
		$res = $this->dispatch($this->listeners[self::LISTENER_RESPONSE], [$this, $request, $response]);
		if ($res instanceof ResponseInterface) {
			return $res;
		}

		// Send to finalizer (simple send response)
		return $this->finalize($request, $response);
	}

	public function addListener(string $type, callable $listener): void
	{
		if (!in_array($type, [self::LISTENER_STARTUP, self::LISTENER_REQUEST, self::LISTENER_ERROR, self::LISTENER_RESPONSE], true)) {
			throw new InvalidStateException(sprintf('Given type "%s" is not supported', $type));
		}

		$this->listeners[$type][] = $listener;
	}

	abstract protected function createInitialRequest(): ServerRequestInterface;

	abstract protected function createInitialResponse(): ResponseInterface;

	abstract protected function finalize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface;

	/**
	 * Send error response without dispatching the request (e.g. 400 Bad Request to HTTP request, which cannot be represented as PSR7 request)
	 *
	 * The middleware chain and its listeners are not invoked, because there is no request to pass to them.
	 * The exception is rethrown by default, because the application does not know how to send the response.
	 */
	protected function catch(Throwable $exception, int $code = 400): ResponseInterface
	{
		throw $exception;
	}

	/**
	 * @param callable[] $handlers
	 * @param mixed[] $arguments
	 */
	protected function dispatch(array $handlers, array $arguments): mixed
	{
		// Default return value
		$ret = null;

		// Iterate over all events
		foreach ($handlers as $handler) {
			// Take all arguments with last return value
			// and pass to callback handler
			$ret = call_user_func_array($handler, array_merge($arguments, $ret === null ? [] : (is_array($ret) ? array_values($ret) : [$ret])));
		}

		return $ret;
	}

}
