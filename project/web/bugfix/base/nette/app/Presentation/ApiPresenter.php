<?php declare(strict_types=1);

namespace App\Presentation;

use App\Core\ApiException;
use App\Model\TokenRepository;
use Nette;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\VoidResponse;
use Nette\Database\Table\ActiveRow;
use Nette\Http\IResponse;
use Nette\Utils\Json;
use Nette\Utils\JsonException;


/**
 * Base of JSON API endpoints. The action from the route is dispatched to method action<Action>(),
 * which returns the response; ApiException is converted to a JSON error response.
 */
abstract class ApiPresenter implements Nette\Application\IPresenter
{
	protected Nette\Http\IRequest $httpRequest;
	protected Nette\Http\IResponse $httpResponse;
	private TokenRepository $tokens;
	private Request $request;
	private ?ActiveRow $user = null;


	final public function injectApi(
		Nette\Http\IRequest $httpRequest,
		Nette\Http\IResponse $httpResponse,
		TokenRepository $tokens,
	): void
	{
		$this->httpRequest = $httpRequest;
		$this->httpResponse = $httpResponse;
		$this->tokens = $tokens;
	}


	final public function run(Request $request): Response
	{
		$this->request = $request;
		$method = 'action' . ucfirst($this->getAction());
		if (!method_exists($this, $method)) {
			throw new Nette\Application\BadRequestException("Unknown action '$method'.");
		}

		try {
			if ($this->requiresAuthentication()) {
				$this->authenticate();
			}
			return $this->$method();

		} catch (ApiException $e) {
			return $this->sendJson($e->payload, $e->getCode());
		}
	}


	protected function requiresAuthentication(): bool
	{
		return true;
	}


	protected function getAction(): string
	{
		return $this->getParameter('action');
	}


	/** Route parameter. */
	protected function getParameter(string $name): string
	{
		return (string) $this->request->getParameter($name);
	}


	/** @return array<string, mixed> query parameters */
	protected function getQuery(): array
	{
		return $this->httpRequest->getQuery();
	}


	/**
	 * Request body decoded from a JSON object.
	 * @return array<string, mixed>
	 * @throws ApiException
	 */
	protected function getBody(): array
	{
		try {
			$body = Json::decode((string) $this->httpRequest->getRawBody());
		} catch (JsonException) {
			throw ApiException::badRequest();
		}

		if (!$body instanceof \stdClass) {
			throw ApiException::badRequest();
		}
		return (array) $body;
	}


	protected function getUser(): ActiveRow
	{
		return $this->user ?? throw new Nette\InvalidStateException('User is not authenticated.');
	}


	protected function getUserId(): int
	{
		return $this->getUser()->id;
	}


	protected function getBearerToken(): ?string
	{
		$header = (string) $this->httpRequest->getHeader('Authorization');
		return preg_match('~^Bearer ([^\s]+)$~D', $header, $m) ? $m[1] : null;
	}


	protected function sendJson(mixed $payload, int $code = IResponse::S200_OK): JsonResponse
	{
		$this->httpResponse->setCode($code);
		return new JsonResponse($payload, 'application/json');
	}


	protected function sendNoContent(): VoidResponse
	{
		$this->httpResponse->setCode(IResponse::S204_NoContent);
		$this->httpResponse->deleteHeader('Content-Type');
		return new VoidResponse;
	}


	/** @throws ApiException */
	private function authenticate(): void
	{
		$token = $this->getBearerToken();
		$this->user = $token === null ? null : $this->tokens->findUser($token);
		if ($this->user === null) {
			throw ApiException::unauthenticated();
		}
	}
}
