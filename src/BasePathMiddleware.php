<?php declare(strict_types = 1);

namespace Contributte\Middlewares;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class BasePathMiddleware implements IMiddleware
{

	private readonly string $basePath;

	public function __construct(string $basePath)
	{
		// Normalize to "/foo/bar" (without trailing slash), "/" for the root
		$this->basePath = '/' . trim($basePath, '/');
	}

	/**
	 * Drop base path from URL
	 *
	 * @param callable(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface $next
	 */
	#[Override]
	public function __invoke(ServerRequestInterface $psr7Request, ResponseInterface $psr7Response, callable $next): ResponseInterface
	{
		$uri = $psr7Request->getUri();

		$path = $uri->getPath();

		// Does URL path start with given base path (whole segments only, "/api" must not match "/apiadmin")?
		// Otherwise skip to next middleware
		if ($this->basePath !== '/' && ($path === $this->basePath || str_starts_with($path, $this->basePath . '/'))) {
			$newPath = substr($path, strlen($this->basePath));
			$psr7Request = $psr7Request->withUri($uri->withPath($newPath === '' ? '/' : $newPath));
		}

		// Pass to next middleware
		return $next($psr7Request, $psr7Response);
	}

}
