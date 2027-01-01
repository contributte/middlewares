<?php declare(strict_types = 1);

namespace Contributte\Middlewares;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class BasicAuthMiddleware implements IMiddleware
{

	/**
	 * Algorithm and cost of a valid hash, i.e. everything before the salt
	 */
	private const string HASH_PARAMETERS = '~^\$(?:2[abxy]\$(?:0[4-9]|[12]\d|3[01])(?=\$[./A-Za-z0-9]{53}$)|argon2id?\$v=\d+\$[^$]+(?=\$[^$]{11,}\$[^$]{16,}$)|[156](?:\$rounds=\d+)?(?=\$[^$]*\$[./A-Za-z0-9]{22,}$))\$~D';

	/** @var array<string, array{unsecured: bool, password: string}> */
	private array $users = [];

	/** @var array<string> Hash of a user for every algorithm and cost used */
	private array $referenceHashes = [];

	public function __construct(
		private readonly string $title = 'Restrict zone',
	)
	{
	}

	public function addUser(string $user, string $password, bool $unsecured = false): self
	{
		$this->users[$user] = [
			'password' => $password,
			'unsecured' => $unsecured,
		];

		if (!$unsecured) {
			$this->referenceHashes[$this->getHashParameters($password)] ??= $password;
		}

		return $this;
	}

	protected function auth(string $user, string $password): bool
	{
		$known = $this->users[$user] ?? null;
		$hash = $known !== null && !$known['unsecured'] ? $known['password'] : null;
		$hashes = $this->referenceHashes;

		if ($hash !== null) {
			$hashes[$this->getHashParameters($hash)] = $hash;
		}

		// One hash of every algorithm and cost is verified for all users (including unknown ones and users
		// with unsecured password), so they cannot be told apart by response time
		$verified = array_map(fn (string $hash): bool => $this->verifyPassword($password, $hash), $hashes);

		return $hash !== null
			? $verified[$this->getHashParameters($hash)]
			: $known !== null && hash_equals($known['password'], $password);
	}

	protected function verifyPassword(string $password, string $hash): bool
	{
		return password_verify($password, $hash);
	}

	/**
	 * @return array{username: string, password: string}|null
	 */
	protected function parseAuthorizationHeader(string $header): ?array
	{
		if (!str_starts_with($header, 'Basic')) {
			return null;
		}

		$header = explode(':', (string) base64_decode(substr($header, 6), true), 2);

		// Invalid basic auth
		if (count($header) !== 2) {
			return null;
		}

		return [
			'username' => $header[0],
			'password' => $header[1],
		];
	}

	/**
	 * Returns algorithm and cost of the hash, hash in an unknown format is verified separately
	 */
	private function getHashParameters(string $hash): string
	{
		return preg_match(self::HASH_PARAMETERS, $hash, $matches) === 1 ? $matches[0] : $hash;
	}

	/**
	 * @param callable(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface $next
	 */
	#[Override]
	public function __invoke(ServerRequestInterface $request, ResponseInterface $response, callable $next): ResponseInterface
	{
		$authorization = $this->parseAuthorizationHeader($request->getHeaderLine('Authorization'));
		if ($authorization !== null && $this->auth($authorization['username'], $authorization['password'])) {
			return $next(
				$request->withAttribute('username', $authorization['username']),
				$response
			);
		}

		return $response
			->withStatus(401)
			->withHeader('WWW-Authenticate', 'Basic realm="' . $this->title . '"');
	}

}
