<?php declare(strict_types = 1);

namespace Contributte\Middlewares;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Drop base path from URL by auto-detection
 */
class AutoBasePathMiddleware implements IMiddleware
{

	// Attributes in ServerRequestInterface
	public const string ATTR_ORIGINAL_PATH = 'contributte.original.path';
	public const string ATTR_BASE_PATH = 'contributte.base.path';
	public const string ATTR_PATH = 'contributte.path';

	/**
	 * @param callable(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface $next
	 */
	#[Override]
	public function __invoke(ServerRequestInterface $psr7Request, ResponseInterface $psr7Response, callable $next): ResponseInterface
	{
		$uri = $psr7Request->getUri();

		// Path is percent-encoded, but SCRIPT_NAME is not (e.g. "/my%20app/" vs. "/my app/"), encoded slash stays encoded
		$path = rawurldecode(str_ireplace('%2F', '%252F', $uri->getPath()));
		$basePath = $path;

		// Base-path auto detection (inspired in @nette/routing)
		$lpath = strtolower($path);
		$serverParams = $psr7Request->getServerParams();

		$script = isset($serverParams['SCRIPT_NAME']) ? strtolower($serverParams['SCRIPT_NAME']) : '';
		if ($lpath !== $script) {
			$max = min(strlen($lpath), strlen($script));
			$i = 0;
			while ($i < $max && $lpath[$i] === $script[$i]) {
				$i++;
			}

			// Cut basePath from URL
			// /foo/bar/test => /test
			// (empty) -> /
			$basePath = $i !== 0 ? substr($basePath, 0, (int) strrpos($basePath, '/', $i - strlen($basePath) - 1) + 1) : '/';
		}

		// Try replace path or just use slash (/)
		$pos = strrpos($basePath, '/');
		if ($pos !== false) {
			// Cut base path by last slash (/) and map it back to the same number of encoded path segments
			$segments = substr_count(substr($basePath, 0, $pos + 1), '/');
			$basePath = implode('/', array_slice(explode('/', $uri->getPath()), 0, $segments)) . '/';
			// Drop part of path (basePath)
			$newPath = substr($uri->getPath(), strlen($basePath));
		} else {
			$newPath = '/';
		}

		// New path always starts with slash (/)
		$newPath = '/' . ltrim($newPath, '/');

		// Update request with new path (fake path) and also provide new attributes
		$psr7Request = $psr7Request
			->withAttribute(self::ATTR_ORIGINAL_PATH, $uri->getPath())
			->withAttribute(self::ATTR_BASE_PATH, $basePath)
			->withAttribute(self::ATTR_PATH, $newPath)
			->withUri($uri->withPath($newPath));

		// Pass to next middleware
		return $next($psr7Request, $psr7Response);
	}

}
