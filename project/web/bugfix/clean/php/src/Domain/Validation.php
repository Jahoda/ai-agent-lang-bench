<?php

declare(strict_types=1);

namespace Ledger\Domain;

use Ledger\Http\ApiException;

/**
 * Collects per-field error codes and raises a 422 when any field failed.
 */
final class Validation
{
    /** @var array<string, string> */
    private array $errors = [];

    public function check(string $field, ?string $code): self
    {
        if ($code !== null) {
            $this->errors[$field] = $code;
        }
        return $this;
    }

    public function passed(): bool
    {
        return $this->errors === [];
    }

    public function assertValid(): void
    {
        if (!$this->passed()) {
            throw ApiException::validation($this->errors);
        }
    }
}
