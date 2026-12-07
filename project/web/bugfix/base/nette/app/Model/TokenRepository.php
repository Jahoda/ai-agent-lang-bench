<?php declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Utils\Random;


/**
 * Opaque bearer tokens; only their SHA-256 hashes are stored.
 */
final class TokenRepository
{
	public function __construct(
		private readonly Explorer $database,
	) {
	}


	public function issue(int $userId): string
	{
		$token = Random::generate(48);
		$this->database->table('token')->insert([
			'hash' => self::hash($token),
			'user_id' => $userId,
		]);
		return $token;
	}


	/** Returns the user owning the token. */
	public function findUser(string $token): ?ActiveRow
	{
		$row = $this->database->table('token')->get(self::hash($token));
		return $row?->ref('user');
	}


	public function revoke(string $token): void
	{
		$this->database->table('token')
			->where('hash', self::hash($token))
			->delete();
	}


	private static function hash(string $token): string
	{
		return hash('sha256', $token);
	}
}
