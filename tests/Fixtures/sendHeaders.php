<?php declare(strict_types = 1);

/**
 * Sends a response after some of its headers have been already sent by other code, used by HttpServer
 */

use Contributte\Middlewares\Application\MiddlewareApplication;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/../../vendor/autoload.php';

header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: private');
header('Vary: Cookie');
header('Set-Cookie: sid=abc', false);

$app = new MiddlewareApplication(fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response
	->withHeader('X-Frame-Options', 'SAMEORIGIN')
	->withHeader('Cache-Control', ['private', 'max-age=60'])
	->withHeader('Vary', 'Origin')
	->withHeader('Set-Cookie', ['sid=abc', 'lang=cs'])
	->withHeader('Content-Type', 'application/json'));
$app->run();
