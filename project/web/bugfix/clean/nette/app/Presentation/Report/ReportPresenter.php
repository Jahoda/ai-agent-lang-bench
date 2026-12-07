<?php declare(strict_types=1);

namespace App\Presentation\Report;

use App\Core\Validation\Rules;
use App\Core\Validation\Validator;
use App\Model\Money;
use App\Model\ReportFacade;
use App\Presentation\ApiPresenter;
use Nette\Application\Responses\JsonResponse;


final class ReportPresenter extends ApiPresenter
{
	public function __construct(
		private readonly ReportFacade $reports,
	) {
	}


	/** GET /reports/{month} */
	public function actionMonth(): JsonResponse
	{
		$v = new Validator(['month' => $this->getParameter('month')]);
		$month = $v->field('month')->string(Rules::isMonth(...))->value();
		$v->ensureValid();

		$report = $this->reports->monthly($this->getUserId(), $month);

		return $this->sendJson([
			'month' => $month,
			'currency' => Money::BaseCurrency,
			'categories' => array_map(
				static fn(array $row): array => ['category' => $row['category']] + self::formatSums($row),
				$report['categories'],
			),
			'total' => self::formatSums($report['total']),
		]);
	}


	/**
	 * @param array{income: int, expense: int, net: int} $sums
	 * @return array{income: string, expense: string, net: string}
	 */
	private static function formatSums(array $sums): array
	{
		return [
			'income' => Money::formatAmount($sums['income']),
			'expense' => Money::formatAmount($sums['expense']),
			'net' => Money::formatAmount($sums['net']),
		];
	}
}
