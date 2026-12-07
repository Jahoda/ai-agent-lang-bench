<?php declare(strict_types=1);

namespace App\Presentation\Rate;

use App\Core\Validation\Rules;
use App\Core\Validation\Validator;
use App\Model\Money;
use App\Model\RateRepository;
use App\Presentation\ApiPresenter;
use Nette\Application\Responses\JsonResponse;


final class RatePresenter extends ApiPresenter
{
	public function __construct(
		private readonly RateRepository $rates,
	) {
	}


	/** GET /rates */
	public function actionList(): JsonResponse
	{
		$data = [];
		foreach ($this->rates->findAll($this->getUserId()) as $currency => $rate) {
			$data[] = self::format($currency, $rate);
		}
		return $this->sendJson(['data' => $data]);
	}


	/** PUT /rates/{currency} */
	public function actionSet(): JsonResponse
	{
		$body = $this->getBody();
		$v = new Validator(['currency' => $this->getParameter('currency')] + $body);
		$currency = $v->field('currency')
			->string(Rules::isCurrency(...))
			->rule(fn(string $currency) => $currency !== Money::BaseCurrency, 'base_currency')
			->value();
		$rate = $v->field('rate')
			->required()
			->string(Money::isRate(...))
			->value();
		$v->ensureValid();

		$rate = Money::parseRate($rate);
		$this->rates->save($this->getUserId(), $currency, $rate);
		return $this->sendJson(self::format($currency, $rate));
	}


	/** @return array{currency: string, rate: string} */
	private static function format(string $currency, int $rate): array
	{
		return ['currency' => $currency, 'rate' => Money::formatRate($rate)];
	}
}
