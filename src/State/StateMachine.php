<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\State;

/**
 * State machine for stateful mock scenarios.
 *
 * Example: Testing an order flow where state changes after each call.
 *
 * $scenario = StateMachine::create('order-flow')
 *     ->initialState('empty')
 *     ->when('empty')
 *         ->on(Mock::post('/cart/add'))
 *         ->respondJson(['success' => true])
 *         ->transitionTo('has-items')
 *     ->when('has-items')
 *         ->on(Mock::post('/checkout'))
 *         ->respondJson(['orderId' => '123'])
 *         ->transitionTo('ordered')
 *     ->when('ordered')
 *         ->on(Mock::get('/order/123'))
 *         ->respondJson(['status' => 'processing']);
 */
class StateMachine
{
    private string $initialState = 'started';

    private string $currentState = 'started';

    /** @var array<string, StateDefinition> */
    private array $states = [];

    private ?StateDefinition $currentDefinition = null;

    private function __construct(
        private readonly string $name
    ) {
    }

    public static function create(string $name): self
    {
        return new self($name);
    }

    public function initialState(string $state): self
    {
        $this->initialState = $state;
        $this->currentState = $state;

        return $this;
    }

    public function when(string $state): StateDefinition
    {
        if (!isset($this->states[$state])) {
            $this->states[$state] = new StateDefinition($this, $state);
        }

        $this->currentDefinition = $this->states[$state];

        return $this->states[$state];
    }

    public function getCurrentState(): string
    {
        return $this->currentState;
    }

    public function setState(string $state): void
    {
        $this->currentState = $state;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getInitialState(): string
    {
        return $this->initialState;
    }

    /**
     * @return array<string, StateDefinition>
     */
    public function getStates(): array
    {
        return $this->states;
    }

    /**
     * Convert to array for sending to server.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $states = [];

        foreach ($this->states as $stateName => $definition) {
            $states[$stateName] = $definition->toArray();
        }

        return [
            'name' => $this->name,
            'initialState' => $this->initialState,
            'currentState' => $this->currentState,
            'states' => $states,
        ];
    }
}
