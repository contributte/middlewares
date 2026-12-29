<?php declare(strict_types = 1);

use Contributte\Tester\Toolkit;
use Tester\Assert;
use Tests\Fixtures\HttpServer;

require_once __DIR__ . '/../../bootstrap.php';

// Client receives every value once, headers with a single value are replaced by all values of the response
Toolkit::test(function (): void {
	$headers = HttpServer::fetchHeaders(__DIR__ . '/../../Fixtures/sendHeaders.php');
	$filter = static fn (string $name): array => array_values(array_filter(
		$headers,
		static fn (string $header): bool => stripos($header, $name . ':') === 0
	));

	Assert::same(['X-Frame-Options: SAMEORIGIN'], $filter('X-Frame-Options'));
	Assert::same(['Cache-Control: private', 'Cache-Control: max-age=60'], $filter('Cache-Control'));
	Assert::same(['Vary: Cookie', 'Vary: Origin'], $filter('Vary'));
	Assert::same(['Set-Cookie: sid=abc', 'Set-Cookie: lang=cs'], $filter('Set-Cookie'));
	Assert::same(['Content-Type: application/json'], $filter('Content-Type'));
});
