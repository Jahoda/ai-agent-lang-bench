<?php declare(strict_types=1);

namespace App\Presentation\User;

use App\Core\Validation\Rules;
use App\Core\Validation\Validator;
use App\Model\UserRepository;
use App\Presentation\ApiPresenter;
use App\Presentation\ResourceFormatter;
use Nette\Application\Responses\JsonResponse;
use Nette\Http\IResponse;


final class UserPresenter extends ApiPresenter
{
	public function __construct(
		private readonly UserRepository $users,
	) {
	}


	protected function requiresAuthentication(): bool
	{
		return $this->getAction() !== 'create';
	}


	/** POST /users */
	public function actionCreate(): JsonResponse
	{
		$v = new Validator($this->getBody());
		$email = $v->field('email')
			->required()
			->string(Rules::isEmail(...))
			->rule(fn(string $email) => $this->users->findByEmail($email) === null, 'taken')
			->value();
		$password = $v->field('password')
			->required()
			->string(Rules::isPassword(...))
			->value();
		$v->ensureValid();

		$user = $this->users->register($email, $password);
		return $this->sendJson(ResourceFormatter::user($user), IResponse::S201_Created);
	}


	/** GET /me */
	public function actionMe(): JsonResponse
	{
		return $this->sendJson(ResourceFormatter::user($this->getUser()));
	}
}
