<?php declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Security\Passwords;


final class UserRepository
{
	public function __construct(
		private readonly Explorer $database,
		private readonly Passwords $passwords,
	) {
	}


	public function get(int $id): ?ActiveRow
	{
		return $this->database->table('user')->get($id);
	}


	public function findByEmail(string $email): ?ActiveRow
	{
		return $this->database->table('user')
			->where('email', mb_strtolower($email))
			->fetch();
	}


	public function register(string $email, string $password): ActiveRow
	{
		return $this->database->table('user')->insert([
			'email' => mb_strtolower($email),
			'password' => $this->passwords->hash($password),
		]);
	}
}
