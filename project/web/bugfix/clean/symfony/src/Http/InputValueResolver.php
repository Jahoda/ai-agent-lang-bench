<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsTargetedValueResolver;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsTargetedValueResolver]
final readonly class InputValueResolver implements ValueResolverInterface
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    /**
     * @return iterable<object>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $attribute = $argument->getAttributesOfType(MapInput::class)[0]
            ?? throw new \LogicException('The argument must have the #[MapInput] attribute.');

        $data = $attribute->fromQuery ? $this->query($request) : $this->body($request);
        foreach ($attribute->routeParameters as $name) {
            $data[$name] = $request->attributes->get($name);
        }

        $class = $argument->getType();
        $input = new $class();
        foreach (array_keys(get_object_vars($input)) as $property) {
            if (\array_key_exists($property, $data)) {
                $input->{$property} = $data[$property];
            }
        }

        $violations = $this->validator->validate($input);
        if (\count($violations) > 0) {
            throw new ValidationFailedException($input, $violations);
        }

        return [$input];
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        try {
            $body = json_decode($request->getContent(), false, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ApiException::badRequest();
        }

        if (!$body instanceof \stdClass) {
            throw ApiException::badRequest();
        }

        return get_object_vars($body);
    }

    /**
     * @return array<string, mixed> the query parameters, without the empty ones
     */
    private function query(Request $request): array
    {
        return array_filter($request->query->all(), static fn (mixed $value) => '' !== $value);
    }
}
