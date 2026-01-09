<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Matcher;

use Psr\Http\Message\ServerRequestInterface;

class GraphQLMatcher implements MatcherInterface
{
    private function __construct(
        private readonly string $type,
        private readonly mixed $value
    ) {
    }

    public static function operationName(string $name): self
    {
        return new self('operationName', $name);
    }

    public static function operationType(string $type): self
    {
        return new self('operationType', $type);
    }

    public static function queryContains(string $fragment): self
    {
        return new self('queryContains', $fragment);
    }

    public static function variable(string $name, mixed $value = null): self
    {
        return new self('variable', ['name' => $name, 'value' => $value]);
    }

    public function matches(ServerRequestInterface $request): bool
    {
        $body = (string) $request->getBody();
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return false;
        }

        return match ($this->type) {
            'operationName' => ($data['operationName'] ?? null) === $this->value,
            'operationType' => $this->matchesOperationType($data),
            'queryContains' => str_contains($data['query'] ?? '', $this->value),
            'variable' => $this->matchesVariable($data),
            default => false,
        };
    }

    private function matchesOperationType(array $data): bool
    {
        $query = $data['query'] ?? '';

        return match ($this->value) {
            'query' => str_starts_with(trim($query), 'query') || !str_starts_with(trim($query), 'mutation'),
            'mutation' => str_starts_with(trim($query), 'mutation'),
            'subscription' => str_starts_with(trim($query), 'subscription'),
            default => false,
        };
    }

    private function matchesVariable(array $data): bool
    {
        $variables = $data['variables'] ?? [];
        $name = $this->value['name'];
        $expectedValue = $this->value['value'];

        if (!array_key_exists($name, $variables)) {
            return false;
        }

        if ($expectedValue === null) {
            return true;
        }

        return $variables[$name] === $expectedValue;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'graphql' => [
                'type' => $this->type,
                'value' => $this->value,
            ],
        ];
    }
}
