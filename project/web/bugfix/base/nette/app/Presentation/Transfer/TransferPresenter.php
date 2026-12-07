<?php declare(strict_types=1);

namespace App\Presentation\Transfer;

use App\Core\Validation\Rules;
use App\Core\Validation\Validator;
use App\Model\AccountRepository;
use App\Model\Money;
use App\Model\TransferFacade;
use App\Presentation\ApiPresenter;
use App\Presentation\ResourceFormatter;
use Nette\Application\Responses\JsonResponse;
use Nette\Database\Table\ActiveRow;
use Nette\Http\IResponse;


final class TransferPresenter extends ApiPresenter
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly TransferFacade $transfers,
	) {
	}


	/** POST /transfers */
	public function actionCreate(): JsonResponse
	{
		$v = new Validator($this->getBody());
		$from = $this->validateAccount($v, 'from');
		$to = $this->validateAccount($v, 'to');
		$date = $v->field('date')->required()->string(Rules::isDate(...))->value();
		$amount = $v->field('amount')
			->required()
			->string(Money::isAmount(...))
			->rule(fn(string $amount) => Money::parseAmount($amount) > 0, 'not_positive')
			->value();

		if ($v->isValid() && $from->id === $to->id) {
			$v->addError('to', 'same_account');
		}
		$v->ensureValid();

		[$out, $in] = $this->transfers->transfer($from, $to, $date, Money::parseAmount($amount));
		return $this->sendJson([
			'from' => ResourceFormatter::transaction($out),
			'to' => ResourceFormatter::transaction($in),
		], IResponse::S201_Created);
	}


	private function validateAccount(Validator $v, string $field): ?ActiveRow
	{
		$account = null;
		$v->field($field)
			->required()
			->rule(function ($name) use (&$account): bool {
				$account = is_string($name) ? $this->accounts->findByName($this->getUserId(), $name) : null;
				return $account !== null;
			}, 'unknown_account');
		return $account;
	}
}
