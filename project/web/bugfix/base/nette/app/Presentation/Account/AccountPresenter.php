<?php declare(strict_types=1);

namespace App\Presentation\Account;

use App\Core\ApiException;
use App\Core\Validation\Rules;
use App\Core\Validation\Validator;
use App\Model\AccountRepository;
use App\Model\CurrencyConverter;
use App\Model\Money;
use App\Presentation\ApiPresenter;
use App\Presentation\ResourceFormatter;
use Nette\Application\Responses\JsonResponse;
use Nette\Http\IResponse;


final class AccountPresenter extends ApiPresenter
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly CurrencyConverter $converter,
	) {
	}


	/** GET /accounts?currency= */
	public function actionList(): JsonResponse
	{
		$userId = $this->getUserId();
		$v = new Validator($this->getQuery());
		$currency = $v->field('currency')
			->string(Rules::isCurrency(...))
			->rule(fn(string $currency) => $this->converter->hasRate($userId, $currency), 'no_rate')
			->value() ?? Money::BaseCurrency;
		$v->ensureValid();

		$data = [];
		$total = 0;
		foreach ($this->accounts->findAll($userId) as $account) {
			$balance = $this->accounts->getBalance($account);
			$data[] = ResourceFormatter::account($account, $balance);
			$total += $this->converter->convert($userId, $balance, $account->currency, $currency);
		}

		return $this->sendJson([
			'data' => $data,
			'total' => ['currency' => $currency, 'amount' => Money::formatAmount($total)],
		]);
	}


	/** POST /accounts */
	public function actionCreate(): JsonResponse
	{
		$userId = $this->getUserId();
		$v = new Validator($this->getBody());
		$name = $v->field('name')
			->required()
			->string(Rules::isName(...))
			->rule(fn(string $name) => $this->accounts->findByName($userId, $name) === null, 'taken')
			->value();
		$currency = $v->field('currency')
			->required()
			->string(Rules::isCurrency(...))
			->rule(fn(string $currency) => $this->converter->hasRate($userId, $currency), 'no_rate')
			->value();
		$v->ensureValid();

		$account = $this->accounts->create($userId, $name, $currency);
		return $this->sendJson(ResourceFormatter::account($account, 0), IResponse::S201_Created);
	}


	/** GET /accounts/{name} */
	public function actionDetail(): JsonResponse
	{
		$account = $this->accounts->findByName($this->getUserId(), $this->getParameter('name'))
			?? throw ApiException::notFound();
		return $this->sendJson(ResourceFormatter::account($account, $this->accounts->getBalance($account)));
	}
}
