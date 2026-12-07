<?php declare(strict_types=1);

namespace App\Presentation\Error;

use Nette;
use Nette\Application\BadRequestException;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Http\IResponse;
use Tracy\ILogger;


/**
 * Turns unmatched routes into 404 and unexpected failures into 500 JSON responses.
 */
final class ErrorPresenter implements Nette\Application\IPresenter
{
	public function __construct(
		private readonly IResponse $httpResponse,
		private readonly ?ILogger $logger = null,
	) {
	}


	public function run(Request $request): Response
	{
		$exception = $request->getParameter('exception');

		if ($exception instanceof BadRequestException) {
			$this->httpResponse->setCode(IResponse::S404_NotFound);
			return new JsonResponse(['error' => 'not_found'], 'application/json');
		}

		$this->logger?->log($exception, ILogger::EXCEPTION);
		$this->httpResponse->setCode(IResponse::S500_InternalServerError);
		return new JsonResponse(['error' => 'internal_error'], 'application/json');
	}
}
