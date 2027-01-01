<?php declare(strict_types = 1);

/**
 * Sends a response without application response in Nette mode, headers of the Nette response are changed meanwhile, used by HttpServer
 *
 * Query parameters:
 *  - initial: headers set in the Nette response before the application is run
 *  - changed: headers set in the Nette response by middleware
 *  - changedCode: status code set in the Nette response by middleware
 *  - responseCode: status code set in the PSR-7 response
 *  - response: list of pairs of a name and a list of values
 */

use Contributte\Middlewares\Application\NetteMiddlewareApplication;
use Nette\Http\RequestFactory;
use Nette\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/../../vendor/autoload.php';

$httpRequest = (new RequestFactory())->fromGlobals();
$httpResponse = new Response();

foreach ($httpRequest->getQuery('initial') ?? [] as $name => $value) {
	$httpResponse->setHeader($name, $value);
}

$app = new NetteMiddlewareApplication(function (ServerRequestInterface $request, ResponseInterface $response) use ($httpRequest, $httpResponse): ResponseInterface {
	foreach ($httpRequest->getQuery('changed') ?? [] as $name => $value) {
		$httpResponse->setHeader($name, $value !== '' ? $value : null);
	}

	if ($httpRequest->getQuery('changedCode') !== null) {
		$httpResponse->setCode((int) $httpRequest->getQuery('changedCode'));
	}

	if ($httpRequest->getQuery('responseCode') !== null) {
		$response = $response->withStatus((int) $httpRequest->getQuery('responseCode'));
	}

	foreach ($httpRequest->getQuery('response') ?? [] as [$name, $values]) {
		$response = $response->withHeader($name, $values);
	}

	return $response;
});
$app->setHttpRequest($httpRequest);
$app->setHttpResponse($httpResponse);
$app->run();
