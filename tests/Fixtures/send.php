<?php declare(strict_types = 1);

/**
 * Sends a response with the status, the reason phrase and the header from query, used by HttpServer
 */

use Contributte\Middlewares\Application\MiddlewareApplication;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/../../vendor/autoload.php';

$app = new MiddlewareApplication(function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
	$query = $request->getQueryParams();
	$response = $response->withStatus((int) $query['status'], $query['reason'] ?? '');

	return isset($query['name']) ? $response->withHeader($query['name'], $query['value']) : $response;
});
$app->run();
