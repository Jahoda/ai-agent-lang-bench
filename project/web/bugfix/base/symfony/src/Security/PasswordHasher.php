<?php

namespace App\Security;

final class PasswordHasher
{
    // Bcrypt ignores bytes after the 72nd, and a 72-character password can be longer in bytes.
    private const string ALGORITHM = \PASSWORD_ARGON2ID;

    /** Verified when the user does not exist, so that the response time does not reveal it. */
    private ?string $dummyHash = null;

    public function hash(string $password): string
    {
        return password_hash($password, self::ALGORITHM);
    }

    public function verify(string $password, ?string $hash): bool
    {
        if (null === $hash) {
            password_verify($password, $this->dummyHash ??= $this->hash('dummy-password'));

            return false;
        }

        return password_verify($password, $hash);
    }
}
