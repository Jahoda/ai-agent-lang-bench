<?php

namespace App\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns every exception into the JSON error format of the API.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class ExceptionListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        $response = match (true) {
            $exception instanceof ValidationFailedException => new JsonResponse(
                ['error' => 'validation', 'fields' => $this->fields($exception)],
                422,
            ),
            $exception instanceof ApiException => new JsonResponse(
                ['error' => $exception->getMessage()],
                $exception->getStatusCode(),
            ),
            // No route matches the path, or none matches it with this method.
            $exception instanceof NotFoundHttpException,
            $exception instanceof MethodNotAllowedHttpException => new JsonResponse(['error' => 'not_found'], 404),
            $exception instanceof HttpExceptionInterface => new JsonResponse(
                ['error' => 'http_error'],
                $exception->getStatusCode(),
            ),
            default => null,
        };

        if (null === $response) {
            $this->logger->error('Unhandled exception: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);
            $response = new JsonResponse(['error' => 'internal_error'], 500);
        }

        $event->setResponse($response);
    }

    /**
     * @return array<string, string> the first violation code of each field
     */
    private function fields(ValidationFailedException $exception): array
    {
        $fields = [];
        foreach ($exception->getViolations() as $violation) {
            $fields[$violation->getPropertyPath()] ??= (string) $violation->getMessage();
        }

        return $fields;
    }
}
