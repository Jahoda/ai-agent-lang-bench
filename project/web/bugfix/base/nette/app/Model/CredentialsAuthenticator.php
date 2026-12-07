<?php declare(strict_types=1);

namespace App\Model;

use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;


/**
 * Verifies e-mail and password of a user.
 */
final class CredentialsAuthenticator implements Authenticator
{
	public function __construct(
		private readonly UserRepository $users,
		private readonly Passwords $passwords,
	) {
	}


	public function authenticate(string $username, string $password): SimpleIdentity
	{
		$user = $this->users->findByEmail($username);
		if (!$user || !$this->passwords->verify($password, $user->password)) {
			throw new AuthenticationException('Invalid credentials.', self::InvalidCredential);
		}

		return new SimpleIdentity($user->id, [], ['email' => $user->email]);
	}
}
