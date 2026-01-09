<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\State\StateMachine;

/**
 * Tests for stateful mock scenarios using state machines.
 */
class StateMachineTest extends TestCase
{
    private MockServer $server;

    private Client $client;

    protected function setUp(): void
    {
        $this->server = MockServer::start();
        $this->client = new Client([
            'base_uri' => $this->server->uri(),
            'http_errors' => false,
        ]);
    }

    protected function tearDown(): void
    {
        $this->server->shutdown();
    }

    #[Test]
    public function stateMachineCreatesWithCorrectName(): void
    {
        $machine = StateMachine::create('test-scenario');
        $this->assertEquals('test-scenario', $machine->getName());
    }

    #[Test]
    public function stateMachineDefaultsToStartedState(): void
    {
        $machine = StateMachine::create('test');
        $this->assertEquals('started', $machine->getCurrentState());
    }

    #[Test]
    public function stateMachineCanSetInitialState(): void
    {
        $machine = StateMachine::create('test')
            ->initialState('idle');

        $this->assertEquals('idle', $machine->getCurrentState());
    }

    #[Test]
    public function stateMachineDefinesStates(): void
    {
        $machine = StateMachine::create('order-flow')
            ->initialState('empty')
            ->when('empty')
                ->on(Mock::post('/cart/add'))
                ->respondJson(['success' => true])
                ->transitionTo('has-items')
            ->when('has-items')
                ->on(Mock::post('/checkout'))
                ->respondJson(['orderId' => '123'])
                ->transitionTo('ordered')
            ->getMachine();

        $states = $machine->getStates();
        $this->assertArrayHasKey('empty', $states);
        $this->assertArrayHasKey('has-items', $states);
    }

    #[Test]
    public function stateMachineConvertsToArray(): void
    {
        $machine = StateMachine::create('test-flow')
            ->initialState('start')
            ->when('start')
                ->on(Mock::get('/api/action'))
                ->respondJson(['state' => 'started'])
                ->transitionTo('next')
            ->getMachine();

        $array = $machine->toArray();

        $this->assertEquals('test-flow', $array['name']);
        $this->assertEquals('start', $array['initialState']);
        $this->assertEquals('start', $array['currentState']);
        $this->assertArrayHasKey('states', $array);
        $this->assertArrayHasKey('start', $array['states']);
    }

    #[Test]
    public function stateDefinitionStayKeepsCurrentState(): void
    {
        $machine = StateMachine::create('loop')
            ->initialState('active')
            ->when('active')
                ->on(Mock::get('/api/status'))
                ->respondJson(['active' => true])
                ->stay()
            ->getMachine();

        $array = $machine->toArray();
        $transitions = $array['states']['active']['transitions'];
        $this->assertEquals('active', $transitions[0]['nextState']);
    }

    #[Test]
    public function orderFlowScenarioIntegration(): void
    {
        $scenario = StateMachine::create('order-flow')
            ->initialState('empty')
            ->when('empty')
                ->on(Mock::post('/cart/add'))
                ->respondJson(['success' => true, 'itemCount' => 1])
                ->transitionTo('has-items')
            ->when('has-items')
                ->on(Mock::get('/cart'))
                ->respondJson(['items' => ['SKU-001'], 'itemCount' => 1])
                ->stay()
            ->when('has-items')
                ->on(Mock::post('/checkout'))
                ->respondJson(['orderId' => 'ORD-123', 'status' => 'pending'])
                ->transitionTo('ordered')
            ->when('ordered')
                ->on(Mock::get('/order/ORD-123'))
                ->respondJson(['orderId' => 'ORD-123', 'status' => 'confirmed'])
            ->getMachine();

        $this->server->addStateMachine($scenario);

        // State: empty -> add to cart
        $addResponse = $this->client->post('/cart/add', ['json' => ['sku' => 'SKU-001']]);
        $this->assertEquals(200, $addResponse->getStatusCode());
        $addData = json_decode((string) $addResponse->getBody(), true);
        $this->assertEquals(1, $addData['itemCount']);

        // Verify state transitioned
        $state = $this->server->getScenarioState('order-flow');
        $this->assertEquals('has-items', $state);

        // State: has-items -> view cart (stays in has-items)
        $cartResponse = $this->client->get('/cart');
        $this->assertEquals(200, $cartResponse->getStatusCode());
        $cartData = json_decode((string) $cartResponse->getBody(), true);
        $this->assertEquals(['SKU-001'], $cartData['items']);

        // State should stay the same
        $state = $this->server->getScenarioState('order-flow');
        $this->assertEquals('has-items', $state);

        // State: has-items -> checkout
        $checkoutResponse = $this->client->post('/checkout');
        $this->assertEquals(200, $checkoutResponse->getStatusCode());
        $checkoutData = json_decode((string) $checkoutResponse->getBody(), true);
        $this->assertEquals('ORD-123', $checkoutData['orderId']);

        // Verify state transitioned
        $state = $this->server->getScenarioState('order-flow');
        $this->assertEquals('ordered', $state);

        // State: ordered -> view order
        $orderResponse = $this->client->get('/order/ORD-123');
        $this->assertEquals(200, $orderResponse->getStatusCode());
        $orderData = json_decode((string) $orderResponse->getBody(), true);
        $this->assertEquals('confirmed', $orderData['status']);
    }

    #[Test]
    public function setScenarioStateDirectly(): void
    {
        $scenario = StateMachine::create('test-state')
            ->initialState('start')
            ->when('start')
                ->on(Mock::get('/api/start'))
                ->respondJson(['state' => 'start'])
            ->when('middle')
                ->on(Mock::get('/api/middle'))
                ->respondJson(['state' => 'middle'])
            ->when('end')
                ->on(Mock::get('/api/end'))
                ->respondJson(['state' => 'end'])
            ->getMachine();

        $this->server->addStateMachine($scenario);

        // Initial state
        $state = $this->server->getScenarioState('test-state');
        $this->assertEquals('start', $state);

        // Set state directly
        $this->server->setScenarioState('test-state', 'middle');
        $state = $this->server->getScenarioState('test-state');
        $this->assertEquals('middle', $state);

        // Verify middle state endpoint now matches
        $response = $this->client->get('/api/middle');
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertEquals('middle', $data['state']);
    }

    #[Test]
    public function resetScenarioToInitialState(): void
    {
        $scenario = StateMachine::create('resettable')
            ->initialState('beginning')
            ->when('beginning')
                ->on(Mock::post('/advance'))
                ->respondJson(['advanced' => true])
                ->transitionTo('end')
            ->getMachine();

        $this->server->addStateMachine($scenario);

        // Advance the state
        $this->client->post('/advance');
        $state = $this->server->getScenarioState('resettable');
        $this->assertEquals('end', $state);

        // Reset
        $this->server->resetScenario('resettable');
        $state = $this->server->getScenarioState('resettable');
        $this->assertEquals('beginning', $state);
    }

    #[Test]
    public function resetAllScenariosResetsEverything(): void
    {
        $scenario1 = StateMachine::create('scenario-1')
            ->initialState('init-1')
            ->when('init-1')
                ->on(Mock::post('/s1/advance'))
                ->respondJson(['ok' => true])
                ->transitionTo('done-1')
            ->getMachine();

        $scenario2 = StateMachine::create('scenario-2')
            ->initialState('init-2')
            ->when('init-2')
                ->on(Mock::post('/s2/advance'))
                ->respondJson(['ok' => true])
                ->transitionTo('done-2')
            ->getMachine();

        $this->server->addStateMachine($scenario1);
        $this->server->addStateMachine($scenario2);

        // Advance both
        $this->client->post('/s1/advance');
        $this->client->post('/s2/advance');

        $this->assertEquals('done-1', $this->server->getScenarioState('scenario-1'));
        $this->assertEquals('done-2', $this->server->getScenarioState('scenario-2'));

        // Reset all
        $this->server->resetAllScenarios();

        $this->assertEquals('init-1', $this->server->getScenarioState('scenario-1'));
        $this->assertEquals('init-2', $this->server->getScenarioState('scenario-2'));
    }

    #[Test]
    public function authenticationFlowScenario(): void
    {
        $authFlow = StateMachine::create('auth')
            ->initialState('unauthenticated')
            ->when('unauthenticated')
                ->on(Mock::post('/auth/login'))
                ->respondJson(['token' => 'abc123', 'expiresIn' => 3600])
                ->transitionTo('authenticated')
            ->when('authenticated')
                ->on(Mock::get('/api/profile'))
                ->respondJson(['id' => 1, 'name' => 'John Doe', 'email' => 'john@example.com'])
                ->stay()
            ->when('authenticated')
                ->on(Mock::post('/auth/logout'))
                ->respondJson(['success' => true])
                ->transitionTo('unauthenticated')
            ->getMachine();

        $this->server->addStateMachine($authFlow);

        // Initially unauthenticated - profile should not match
        $profileBeforeLogin = $this->client->get('/api/profile');
        $this->assertEquals(404, $profileBeforeLogin->getStatusCode());

        // Login
        $loginResponse = $this->client->post('/auth/login', [
            'json' => ['username' => 'john', 'password' => 'secret'],
        ]);
        $this->assertEquals(200, $loginResponse->getStatusCode());
        $loginData = json_decode((string) $loginResponse->getBody(), true);
        $this->assertEquals('abc123', $loginData['token']);

        // Now authenticated - profile should work
        $profileResponse = $this->client->get('/api/profile');
        $this->assertEquals(200, $profileResponse->getStatusCode());
        $profileData = json_decode((string) $profileResponse->getBody(), true);
        $this->assertEquals('John Doe', $profileData['name']);

        // Logout
        $logoutResponse = $this->client->post('/auth/logout');
        $this->assertEquals(200, $logoutResponse->getStatusCode());

        // Back to unauthenticated
        $state = $this->server->getScenarioState('auth');
        $this->assertEquals('unauthenticated', $state);
    }
}
