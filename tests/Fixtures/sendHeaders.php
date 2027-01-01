<?php declare(strict_types = 1);

/**
 * Sends the headers of a response after some headers have been already sent by other code, used by HttpServer
 *
 * Query parameters:
 *  - sent: list of headers sent by other code
 *  - response: list of pairs of a name and a list of values
 */

use Contributte\Middlewares\Application\MiddlewareApplication;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/../../vendor/autoload.php';

$query = Psr7ServerRequestFactory::fromGlobal()->getQueryParams();

foreach ($query['sent'] ?? [] as $header) {
	header($header, false);
}

$app = new MiddlewareApplication(function (ServerRequestInterface $request, ResponseInterface $response) use ($query): ResponseInterface {
	foreach ($query['response'] ?? [] as [$name, $values]) {
		$response = $response->withHeader($name, $values);
	}

	return $response;
});
$app->run();
