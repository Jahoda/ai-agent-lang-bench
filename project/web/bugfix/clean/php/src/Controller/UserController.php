<?php

declare(strict_types=1);

namespace Ledger\Controller;

use Ledger\Database;
use Ledger\Domain\Rules;
use Ledger\Domain\Validation;
use Ledger\Http\ApiException;
use Ledger\Http\Auth;
use Ledger\Http\Request;
use Ledger\Http\Response;
use Ledger\Repository\TokenRepository;
use Ledger\Repository\UserRepository;

final class UserController
{
    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly TokenRepository $tokens,
    ) {
    }

    public function register(Request $request): Response
    {
        $body = $request->json();
        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;

        return $this->db->transaction(function () use ($email, $password): Response {
            (new Validation())
                ->check('email', Rules::required($email)
                    ?? Rules::email($email)
                    ?? ($this->users->findByEmail($email) !== null ? 'taken' : null))
                ->check('password', Rules::required($password) ?? Rules::password($password))
                ->assertValid();

            $id = $this->users->create($email, password_hash(self::prehash($password), PASSWORD_DEFAULT));
            return Response::created(['id' => $id, 'email' => strtolower($email)]);
        });
    }

    public function login(Request $request): Response
    {
        $body = $request->json();
        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;

        (new Validation())
            ->check('email', Rules::required($email))
            ->check('password', Rules::required($password))
            ->assertValid();

        $user = is_string($email) && is_string($password) ? $this->users->findByEmail($email) : null;
        if ($user === null || !password_verify(self::prehash($password), $user['password_hash'])) {
            throw ApiException::invalidCredentials();
        }

        return Response::created(['token' => $this->tokens->issue((int) $user['id'])]);
    }

    public function logout(Request $request, array $params, Auth $auth): Response
    {
        $this->tokens->revoke($auth->token);
        return Response::noContent();
    }

    public function me(Request $request, array $params, Auth $auth): Response
    {
        $user = $this->users->find($auth->userId) ?? throw ApiException::unauthenticated();
        return Response::json(['id' => (int) $user['id'], 'email' => $user['email']]);
    }

    /**
     * Bcrypt only uses the first 72 bytes; hashing first keeps every character significant.
     */
    private static function prehash(string $password): string
    {
        return base64_encode(hash('sha256', $password, true));
    }
}
