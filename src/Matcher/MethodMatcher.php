<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Matcher;

use Psr\Http\Message\ServerRequestInterface;

class MethodMatcher implements MatcherInterface
{
    public function __construct(
        private readonly string $method
    ) {
    }

    public function matches(ServerRequestInterface $request): bool
    {
        return strtoupper($request->getMethod()) === strtoupper($this->method);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['method' => strtoupper($this->method)];
    }
}
