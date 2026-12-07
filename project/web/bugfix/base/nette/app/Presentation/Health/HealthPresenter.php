<?php declare(strict_types=1);

namespace App\Presentation\Health;

use App\Presentation\ApiPresenter;
use Nette\Application\Responses\JsonResponse;


final class HealthPresenter extends ApiPresenter
{
	protected function requiresAuthentication(): bool
	{
		return false;
	}


	public function actionDefault(): JsonResponse
	{
		return $this->sendJson(['status' => 'ok']);
	}
}
