<?php declare(strict_types = 1);

namespace Contributte\Middlewares;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class MethodOverrideMiddleware implements IMiddleware
{

	public const string OVERRIDE_HEADER = 'X-HTTP-Method-Override';

	/** @var list<string> */
	private array $allowedMethods;

	/**
	 * @param list<string> $allowedMethods Methods, which POST request can be overridden to
	 */
	public function __construct(array $allowedMethods = ['PUT', 'PATCH', 'DELETE'])
	{
		$this->allowedMethods = array_map(strtoupper(...), $allowedMethods);
	}

	/**
	 * @param callable(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface $next
	 */
	#[Override]
	public function __invoke(ServerRequestInterface $request, ResponseInterface $response, callable $next): ResponseInterface
	{
		// Only POST requests can override the method (same as Nette and Symfony)
		$method = strtoupper($request->getHeaderLine(self::OVERRIDE_HEADER));
		if ($method === '' || strtoupper($request->getMethod()) !== 'POST') {
			return $next($request, $response);
		}

		// Safe methods (GET, HEAD) are cached and not protected against CSRF, so POST must not become one of them
		if (!in_array($method, $this->allowedMethods, true)) {
			$response->getBody()->write((string) json_encode([
				'status' => 'error',
				'message' => sprintf('Invalid %s header', self::OVERRIDE_HEADER),
				'code' => 400,
			]));

			return $response
				->withHeader('Content-Type', 'application/json')
				->withStatus(400);
		}

		return $next($request->withMethod($method), $response);
	}

}
