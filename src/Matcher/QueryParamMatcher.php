<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Matcher;

use Psr\Http\Message\ServerRequestInterface;

class QueryParamMatcher implements MatcherInterface
{
    public function __construct(
        private readonly string $name,
        private readonly ?string $value = null
    ) {
    }

    public static function exists(string $name): self
    {
        return new self($name);
    }

    public static function equals(string $name, string $value): self
    {
        return new self($name, $value);
    }

    public function matches(ServerRequestInterface $request): bool
    {
        $queryParams = $request->getQueryParams();

        if (!array_key_exists($this->name, $queryParams)) {
            return false;
        }

        if ($this->value === null) {
            return true;
        }

        return $queryParams[$this->name] === $this->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'queryParam' => [
                'name' => $this->name,
                'value' => $this->value,
            ],
        ];
    }
}
