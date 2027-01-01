<?php declare(strict_types = 1);

use Contributte\Tester\Toolkit;
use Tester\Assert;
use Tests\Fixtures\HttpServer;

require_once __DIR__ . '/../../bootstrap.php';

/**
 * @param array<string, string> $initial Headers set in the Nette response before the application is run
 * @param array<string, string> $changed Headers set in the Nette response later, empty value removes the header
 * @param array<string, list<string>> $response Headers set in the PSR-7 response
 * @return list<string> Headers received by the client, without the ones which are not in $initial
 */
$fetchHeaders = static function (array $initial, array $changed, array $response = []): array {
	$pairs = [];
	foreach ($response as $name => $values) {
		$pairs[] = [$name, $values];
	}

	$names = array_map(strtolower(...), array_keys($initial));
	$headers = HttpServer::fetchHeaders(
		__DIR__ . '/../../Fixtures/sendNetteHeaders.php',
		['initial' => $initial, 'changed' => $changed, 'response' => $pairs]
	);

	return array_values(array_filter(
		$headers,
		static fn (string $header): bool => in_array(strtolower(explode(':', $header, 2)[0]), $names, true)
	));
};

// Headers which are not changed are sent once
Toolkit::test(function () use ($fetchHeaders): void {
	Assert::same(
		['X-Frame-Options: SAMEORIGIN', 'Vary: Cookie'],
		$fetchHeaders(['X-Frame-Options' => 'SAMEORIGIN', 'Vary' => 'Cookie'], [])
	);
});

// Headers changed in the Nette response are not reverted to the initial ones
Toolkit::test(function () use ($fetchHeaders): void {
	Assert::equal(
		['X-Frame-Options: DENY', 'Cache-Control: no-store', 'Content-Type: application/json', 'X-App: b'],
		$fetchHeaders(
			['X-Frame-Options' => 'SAMEORIGIN', 'Cache-Control' => 'public', 'Content-Type' => 'text/html; charset=utf-8', 'X-App' => 'a'],
			['X-Frame-Options' => 'DENY', 'Cache-Control' => 'no-store', 'Content-Type' => 'application/json', 'X-App' => 'b']
		)
	);
	Assert::same([], $fetchHeaders(['X-Frame-Options' => 'SAMEORIGIN'], ['X-Frame-Options' => '']));
});

// Headers changed in the PSR-7 response have priority
Toolkit::test(function () use ($fetchHeaders): void {
	Assert::same(
		['Cache-Control: no-store'],
		$fetchHeaders(['Cache-Control' => 'public'], [], ['cache-control' => ['no-store']])
	);
	Assert::same(
		['Cache-Control: no-store'],
		$fetchHeaders(['Cache-Control' => 'public'], ['Cache-Control' => 'private'], ['Cache-Control' => ['no-store']])
	);
});

// Status code changed in the PSR-7 response has priority to the one changed in the Nette response
Toolkit::test(function (): void {
	$cases = [
		[[], 200],
		[['changedCode' => 429], 429],
		[['responseCode' => 404], 404],
		[['changedCode' => 429, 'responseCode' => 404], 404],
	];

	foreach ($cases as [$query, $code]) {
		$headers = HttpServer::fetchHeaders(__DIR__ . '/../../Fixtures/sendNetteHeaders.php', $query);
		Assert::match('HTTP/1.%d% ' . $code . ' %a%', $headers[0]);
	}
});
