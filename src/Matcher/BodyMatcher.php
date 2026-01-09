<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Matcher;

use Psr\Http\Message\ServerRequestInterface;

class BodyMatcher implements MatcherInterface
{
    private function __construct(
        private readonly string $type,
        private readonly mixed $value
    ) {
    }

    public static function exact(string $body): self
    {
        return new self('exact', $body);
    }

    public static function contains(string $substring): self
    {
        return new self('contains', $substring);
    }

    public static function regex(string $pattern): self
    {
        return new self('regex', $pattern);
    }

    public static function json(array $expected): self
    {
        return new self('json', $expected);
    }

    public static function jsonPath(string $path, mixed $expected): self
    {
        return new self('jsonPath', ['path' => $path, 'value' => $expected]);
    }

    public function matches(ServerRequestInterface $request): bool
    {
        $body = (string) $request->getBody();

        return match ($this->type) {
            'exact' => $body === $this->value,
            'contains' => str_contains($body, $this->value),
            'regex' => (bool) preg_match($this->value, $body),
            'json' => $this->matchesJson($body),
            'jsonPath' => $this->matchesJsonPath($body),
            default => false,
        };
    }

    private function matchesJson(string $body): bool
    {
        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        return $this->arrayContains($decoded, $this->value);
    }

    private function arrayContains(array $haystack, array $needle): bool
    {
        foreach ($needle as $key => $value) {
            if (!array_key_exists($key, $haystack)) {
                return false;
            }

            if (is_array($value)) {
                if (!is_array($haystack[$key]) || !$this->arrayContains($haystack[$key], $value)) {
                    return false;
                }
            } elseif ($haystack[$key] !== $value) {
                return false;
            }
        }

        return true;
    }

    private function matchesJsonPath(string $body): bool
    {
        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        $path = $this->value['path'];
        $expected = $this->value['value'];

        $parts = explode('.', $path);
        $current = $decoded;

        foreach ($parts as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return false;
            }
            $current = $current[$part];
        }

        return $current === $expected;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'body' => [
                'type' => $this->type,
                'value' => $this->value,
            ],
        ];
    }
}
