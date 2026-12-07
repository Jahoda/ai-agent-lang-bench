<?php declare(strict_types=1);

namespace App\Presentation\Token;

use App\Core\ApiException;
use App\Core\Validation\Validator;
use App\Model\CredentialsAuthenticator;
use App\Model\TokenRepository;
use App\Presentation\ApiPresenter;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\VoidResponse;
use Nette\Http\IResponse;
use Nette\Security\AuthenticationException;


final class TokenPresenter extends ApiPresenter
{
	public function __construct(
		private readonly CredentialsAuthenticator $authenticator,
		private readonly TokenRepository $tokens,
	) {
	}


	protected function requiresAuthentication(): bool
	{
		return $this->getAction() !== 'create';
	}


	/** POST /tokens */
	public function actionCreate(): JsonResponse
	{
		$v = new Validator($this->getBody());
		$email = $v->field('email')->required()->value();
		$password = $v->field('password')->required()->value();
		$v->ensureValid();

		if (!is_string($email) || !is_string($password)) {
			throw ApiException::invalidCredentials();
		}

		try {
			$identity = $this->authenticator->authenticate($email, $password);
		} catch (AuthenticationException) {
			throw ApiException::invalidCredentials();
		}

		$token = $this->tokens->issue((int) $identity->getId());
		return $this->sendJson(['token' => $token], IResponse::S201_Created);
	}


	/** DELETE /tokens/current */
	public function actionRevoke(): VoidResponse
	{
		$this->tokens->revoke((string) $this->getBearerToken());
		return $this->sendNoContent();
	}
}
