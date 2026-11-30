<?php

declare(strict_types=1);

namespace App\ValueObjects;

use function App\Helpers\parseScopes;

final readonly class ScopeSet
{
    /** @param list<string> $scopes */
    public function __construct(public array $scopes)
    {
    }

    public static function fromString(string $scope): self
    {
        return new self(parseScopes($scope));
    }

    public function contains(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    public function isSubsetOf(self $other): bool
    {
        return array_diff($this->scopes, $other->scopes) === [];
    }

    public function first(): ?string
    {
        return array_first($this->scopes);
    }

    public function last(): ?string
    {
        return array_last($this->scopes);
    }

    public function toString(): string
    {
        return implode(' ', $this->scopes);
    }
}
