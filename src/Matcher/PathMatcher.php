<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Matcher;

use Psr\Http\Message\ServerRequestInterface;

class PathMatcher implements MatcherInterface
{
    private function __construct(
        private readonly string $path,
        private readonly string $type = 'exact'
    ) {
    }

    public static function exact(string $path): self
    {
        return new self($path, 'exact');
    }

    public static function startsWith(string $prefix): self
    {
        return new self($prefix, 'prefix');
    }

    public static function regex(string $pattern): self
    {
        return new self($pattern, 'regex');
    }

    public static function pattern(string $pattern): self
    {
        return self::regex($pattern);
    }

    public function matches(ServerRequestInterface $request): bool
    {
        $requestPath = $request->getUri()->getPath();

        return match ($this->type) {
            'exact' => $requestPath === $this->path,
            'prefix' => str_starts_with($requestPath, $this->path),
            'regex' => (bool) preg_match($this->path, $requestPath),
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return match ($this->type) {
            'exact' => ['path' => $this->path],
            'prefix' => ['pathPrefix' => $this->path],
            'regex' => ['pathRegex' => $this->path],
            default => ['path' => $this->path],
        };
    }
}
