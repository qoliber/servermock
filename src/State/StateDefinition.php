<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\State;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\Response;

class StateDefinition
{
    /** @var array<int, StateTransition> */
    private array $transitions = [];

    private ?StateTransition $currentTransition = null;

    public function __construct(
        private readonly StateMachine $machine,
        private readonly string $state
    ) {
    }

    /**
     * Define a mock that triggers in this state.
     */
    public function on(Mock $mock): self
    {
        $this->currentTransition = new StateTransition($mock);
        $this->transitions[] = $this->currentTransition;

        return $this;
    }

    /**
     * Set the response for the current transition.
     *
     * @param array<string, mixed> $data
     */
    public function respondJson(array $data, int $status = 200): self
    {
        if ($this->currentTransition !== null) {
            $this->currentTransition->setResponse(Response::json($data, $status));
        }

        return $this;
    }

    /**
     * Set a custom response for the current transition.
     */
    public function respondWith(Response $response): self
    {
        if ($this->currentTransition !== null) {
            $this->currentTransition->setResponse($response);
        }

        return $this;
    }

    /**
     * Set the next state after this transition.
     */
    public function transitionTo(string $nextState): self
    {
        if ($this->currentTransition !== null) {
            $this->currentTransition->setNextState($nextState);
        }

        return $this;
    }

    /**
     * Stay in the current state (explicit).
     */
    public function stay(): self
    {
        return $this->transitionTo($this->state);
    }

    /**
     * Go back to defining states on the machine.
     */
    public function when(string $state): StateDefinition
    {
        return $this->machine->when($state);
    }

    /**
     * Get the parent state machine.
     */
    public function getMachine(): StateMachine
    {
        return $this->machine;
    }

    /**
     * End this state definition and return to the machine.
     */
    public function end(): StateMachine
    {
        return $this->machine;
    }

    public function getState(): string
    {
        return $this->state;
    }

    /**
     * @return array<int, StateTransition>
     */
    public function getTransitions(): array
    {
        return $this->transitions;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'transitions' => array_map(fn (StateTransition $t) => $t->toArray(), $this->transitions),
        ];
    }
}
