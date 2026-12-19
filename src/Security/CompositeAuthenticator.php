<?php declare(strict_types = 1);

namespace Contributte\Middlewares\Security;

use Override;
use Psr\Http\Message\ServerRequestInterface;

class CompositeAuthenticator implements IAuthenticator
{

	/** @var IAuthenticator[] */
	private array $authenticators = [];

	public function addAuthenticator(IAuthenticator $authenticator): void
	{
		$this->authenticators[] = $authenticator;
	}

	#[Override]
	public function authenticate(ServerRequestInterface $request): mixed
	{
		foreach ($this->authenticators as $authenticator) {
			$identity = $authenticator->authenticate($request);
			// Any falsy value (e.g. null, false or []) means no identity, try next authenticator
			if ((bool) $identity) {
				return $identity;
			}
		}

		return false;
	}

}
