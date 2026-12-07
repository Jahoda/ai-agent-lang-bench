<?php declare(strict_types=1);

namespace App\Presentation\Transaction;

use App\Core\ApiException;
use App\Core\Validation\Rules;
use App\Core\Validation\Validator;
use App\Model\AccountRepository;
use App\Model\Money;
use App\Model\TransactionRepository;
use App\Presentation\ApiPresenter;
use App\Presentation\ResourceFormatter;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\VoidResponse;
use Nette\Database\Table\ActiveRow;
use Nette\Http\IResponse;


final class TransactionPresenter extends ApiPresenter
{
	private const int DefaultPerPage = 20;
	private const int MaxPerPage = 100;


	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly TransactionRepository $transactions,
	) {
	}


	/** GET /accounts/{name}/transactions?from=&to=&category=&page=&per_page= */
	public function actionList(): JsonResponse
	{
		$account = $this->getAccount();
		$v = new Validator($this->getQuery());
		$filter = [
			'from' => $v->field('from')->string(Rules::isDate(...))->value(),
			'to' => $v->field('to')->string(Rules::isDate(...))->value(),
			'category' => $v->field('category')->string(Rules::isName(...))->value(),
		];
		$page = $v->field('page')->string(Rules::isPositiveInteger(...))->value();
		$perPage = $v->field('per_page')->string(fn($s) => Rules::isPositiveInteger($s, self::MaxPerPage))->value();
		$v->ensureValid();

		$page = (int) ($page ?? 1); // saturates at PHP_INT_MAX, which is past the end anyway
		$perPage = (int) ($perPage ?? self::DefaultPerPage);
		[$rows, $total] = $this->transactions->search($account, $filter, $page, $perPage);

		return $this->sendJson([
			'data' => array_map(ResourceFormatter::transaction(...), $rows),
			'page' => $page,
			'per_page' => $perPage,
			'total' => $total,
		]);
	}


	/** POST /accounts/{name}/transactions */
	public function actionCreate(): JsonResponse
	{
		$account = $this->getAccount();
		$v = new Validator($this->getBody());
		$date = $v->field('date')->required()->string(Rules::isDate(...))->value();
		$amount = $v->field('amount')
			->required()
			->string(Money::isAmount(...))
			->rule(fn(string $amount) => Money::parseAmount($amount) !== 0, 'zero')
			->value();
		$category = $v->field('category')->required()->string(Rules::isName(...))->value();
		$note = $v->field('note')->string(Rules::isNote(...))->value() ?? '';
		$v->ensureValid();

		$transaction = $this->transactions->add($account, $date, Money::parseAmount($amount), $category, $note);
		return $this->sendJson(ResourceFormatter::transaction($transaction), IResponse::S201_Created);
	}


	/** GET /transactions/{id} */
	public function actionDetail(): JsonResponse
	{
		return $this->sendJson(ResourceFormatter::transaction($this->getTransaction()));
	}


	/** DELETE /transactions/{id} */
	public function actionDelete(): VoidResponse
	{
		$this->transactions->delete($this->getTransaction());
		return $this->sendNoContent();
	}


	private function getAccount(): ActiveRow
	{
		return $this->accounts->findByName($this->getUserId(), $this->getParameter('name'))
			?? throw ApiException::notFound();
	}


	private function getTransaction(): ActiveRow
	{
		$id = $this->getParameter('id');
		$transaction = Rules::isPositiveInteger($id, PHP_INT_MAX)
			? $this->transactions->find($this->getUserId(), (int) $id)
			: null;
		return $transaction ?? throw ApiException::notFound();
	}
}
