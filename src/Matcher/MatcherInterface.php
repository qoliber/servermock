<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Matcher;

use Psr\Http\Message\ServerRequestInterface;

interface MatcherInterface
{
    public function matches(ServerRequestInterface $request): bool;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
