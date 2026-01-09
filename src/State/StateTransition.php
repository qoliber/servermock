<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\State;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\Response;

class StateTransition
{
    private ?Response $response = null;

    private ?string $nextState = null;

    public function __construct(
        private readonly Mock $mock
    ) {
    }

    public function setResponse(Response $response): void
    {
        $this->response = $response;
    }

    public function setNextState(string $state): void
    {
        $this->nextState = $state;
    }

    public function getMock(): Mock
    {
        return $this->mock;
    }

    public function getResponse(): ?Response
    {
        return $this->response;
    }

    public function getNextState(): ?string
    {
        return $this->nextState;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $stub = $this->mock->build();
        $matchers = [];

        foreach ($stub->getMatchers() as $matcher) {
            $matchers = array_merge($matchers, $matcher->toArray());
        }

        return [
            'matchers' => $matchers,
            'response' => $this->response !== null ? [
                'status' => $this->response->getStatus(),
                'headers' => $this->response->getHeaders(),
                'body' => $this->response->getBody(),
            ] : null,
            'nextState' => $this->nextState,
        ];
    }
}
