<?php declare(strict_types = 1);

namespace Contributte\Middlewares;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class BasicAuthMiddleware implements IMiddleware
{

	/** @var array<string, array{unsecured: bool, password: string}> */
	private array $users = [];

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

		return $this;
	}

	protected function auth(string $user, string $password): bool
	{
		$known = $this->users[$user] ?? null;

		if ($known !== null && $known['unsecured'] === false) {
			return $this->verifyPassword($password, $known['password']);
		}

		// Unknown users and users with unsecured password take as long as users with hashed password,
		// so they cannot be told apart by response time. Hash of a configured user has the same algorithm and cost.
		$hash = $this->getReferenceHash();
		if ($hash !== null) {
			$this->verifyPassword($password, $hash);
		}

		return $known !== null && hash_equals($known['password'], $password);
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
		// Authentication scheme is case-insensitive (RFC 7617)
		if (preg_match('#^Basic\s+(\S+)\s*$#iD', $header, $matches) !== 1) {
			return null;
		}

		$header = explode(':', (string) base64_decode($matches[1], true), 2);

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
	 * Returns password hash of the first user with hashed password, if any
	 */
	private function getReferenceHash(): ?string
	{
		foreach ($this->users as $user) {
			if ($user['unsecured'] === false) {
				return $user['password'];
			}
		}

		return null;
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
