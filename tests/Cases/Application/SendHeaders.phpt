<?php declare(strict_types = 1);

use Contributte\Tester\Toolkit;
use Tester\Assert;
use Tests\Fixtures\HttpServer;

require_once __DIR__ . '/../../bootstrap.php';

/**
 * @param list<string> $sent Headers sent by other code
 * @param array<string, list<string>> $response Headers of the response
 * @return list<string> Headers received by the client, without the ones which are not in $response
 */
$fetchHeaders = static function (array $sent, array $response): array {
	$pairs = [];
	foreach ($response as $name => $values) {
		$pairs[] = [$name, $values];
	}

	$names = array_map(strtolower(...), array_keys($response));
	$headers = HttpServer::fetchHeaders(__DIR__ . '/../../Fixtures/sendHeaders.php', ['sent' => $sent, 'response' => $pairs]);

	return array_values(array_filter(
		$headers,
		static fn (string $header): bool => in_array(strtolower(explode(':', $header, 2)[0]), $names, true)
	));
};

// Headers of the response are sent when no other code has sent them
Toolkit::test(function () use ($fetchHeaders): void {
	Assert::same(
		['X-App: a', 'X-App: b', 'Cache-Control: private', 'Cache-Control: max-age=60'],
		$fetchHeaders([], ['X-App' => ['a', 'b'], 'Cache-Control' => ['private', 'max-age=60']])
	);
});

// Sent values are not sent again, new ones are appended
Toolkit::test(function () use ($fetchHeaders): void {
	Assert::same(
		['X-Frame-Options: SAMEORIGIN', 'Vary: Cookie', 'Set-Cookie: sid=abc', 'Vary: Origin', 'Set-Cookie: lang=cs'],
		$fetchHeaders(
			['X-Frame-Options: SAMEORIGIN', 'Vary: Cookie', 'Set-Cookie: sid=abc'],
			['X-Frame-Options' => ['SAMEORIGIN'], 'Vary' => ['Origin'], 'Set-Cookie' => ['sid=abc', 'lang=cs']]
		)
	);
});

// Headers with a single value are replaced by all values of the response
Toolkit::test(function () use ($fetchHeaders): void {
	Assert::same(['Cache-Control: no-store'], $fetchHeaders(['Cache-Control: no-cache'], ['Cache-Control' => ['no-store']]));
	Assert::same(
		['Cache-Control: private', 'Cache-Control: max-age=60'],
		$fetchHeaders(['Cache-Control: private'], ['Cache-Control' => ['private', 'max-age=60']])
	);
	Assert::same(['Content-Type: application/json'], $fetchHeaders(['Content-Type: text/html'], ['Content-Type' => ['text/plain', 'application/json']]));
});

// Sent headers are compared by name regardless of case and by value
Toolkit::test(function () use ($fetchHeaders): void {
	$cases = [
		[['x-app: a', 'X-App: b'], ['a', 'b'], ['x-app: a', 'X-App: b']],
		[['X-App: a', 'X-App: b'], ['b', 'a'], ['X-App: a', 'X-App: b']],
		// Nette returns only the last value of a header, the others must not be lost
		[['X-App: a', 'X-App: b'], ['b'], ['X-App: a', 'X-App: b']],
		[['X-App: a'], ['b'], ['X-App: a', 'X-App: b']],
		// The same value is sent as many times as it is set
		[['X-App: a'], ['a', 'a'], ['X-App: a', 'X-App: a']],
		[['X-App: http://a:80/'], ['http://a:80/'], ['X-App: http://a:80/']],
		[['X-App-Name: a'], ['a'], ['X-App: a']],
	];

	foreach ($cases as [$sent, $values, $expected]) {
		Assert::same($expected, $fetchHeaders($sent, ['X-App' => $values]));
	}
});
