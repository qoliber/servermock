<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Qoliber\ServerMock\Proxy\ProxyConfig;
use Qoliber\ServerMock\State\StateMachine;

class MockServer
{
    /** @var MockServer[] */
    private static array $instances = [];

    private string $host = '127.0.0.1';

    private int $port = 0;

    /** @var resource|null */
    private $process = null;

    /** @var array<int, resource>|null */
    private ?array $pipes = null;

    private ?Client $adminClient = null;

    /** @var array<int, Stub> */
    private array $localStubs = [];

    private ProxyConfig $proxyConfig;

    private function __construct()
    {
        $this->proxyConfig = new ProxyConfig();
    }

    /**
     * Enable proxy mode - forward unmatched requests to a real server.
     */
    public function enableProxy(string $targetUrl, bool $record = false): self
    {
        $this->proxyConfig->enable($targetUrl);

        if ($record) {
            $this->proxyConfig->withRecording();
        }

        $this->sendProxyConfig();

        return $this;
    }

    public function disableProxy(): self
    {
        $this->proxyConfig->disable();
        $this->sendProxyConfig();

        return $this;
    }

    private function sendProxyConfig(): void
    {
        try {
            $this->adminClient->post('/__admin/proxy', [
                'json' => $this->proxyConfig->toArray(),
            ]);
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to configure proxy: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<int, array{request: array<string, mixed>, response: array<string, mixed>}>
     */
    public function getProxyRecordings(): array
    {
        try {
            $response = $this->adminClient->get('/__admin/proxy/recordings');
            $data = json_decode((string) $response->getBody(), true);

            return $data['recordings'] ?? [];
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to get proxy recordings: ' . $e->getMessage(), 0, $e);
        }
    }

    public function clearProxyRecordings(): self
    {
        try {
            $this->adminClient->delete('/__admin/proxy/recordings');
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to clear proxy recordings: ' . $e->getMessage(), 0, $e);
        }

        return $this;
    }

    public static function start(string $host = '127.0.0.1', int $port = 0): self
    {
        $server = new self();
        $server->host = $host;
        $server->port = $port;
        $server->boot();

        self::$instances[] = $server;

        return $server;
    }

    public static function shutdownAll(): void
    {
        foreach (self::$instances as $instance) {
            $instance->shutdown();
        }

        self::$instances = [];
    }

    private function boot(): void
    {
        $bootstrapScript = __DIR__ . '/Server/server-bootstrap.php';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $this->process = proc_open(
            [PHP_BINARY, $bootstrapScript, $this->host, (string) $this->port],
            $descriptors,
            $this->pipes
        );

        if (!is_resource($this->process)) {
            throw new \RuntimeException('Failed to start mock server process');
        }

        stream_set_blocking($this->pipes[1], false);

        $startTime = microtime(true);
        $timeout = 5.0;
        $address = null;

        while (microtime(true) - $startTime < $timeout) {
            $line = fgets($this->pipes[1]);

            if ($line !== false && str_starts_with($line, 'SERVERMOCK_READY:')) {
                $address = trim(substr($line, strlen('SERVERMOCK_READY:')));
                break;
            }

            usleep(10000);
        }

        if ($address === null) {
            $this->shutdown();
            throw new \RuntimeException('Mock server failed to start within timeout');
        }

        if (preg_match('/.*:(\d+)$/', $address, $matches)) {
            $this->port = (int) $matches[1];
        }

        $this->adminClient = new Client([
            'base_uri' => $this->uri(),
            'http_errors' => false,
            'timeout' => 30,
        ]);

        $this->waitForReady();
    }

    private function waitForReady(): void
    {
        $startTime = microtime(true);
        $timeout = 5.0;

        while (microtime(true) - $startTime < $timeout) {
            try {
                $response = $this->adminClient->get('/__admin/health');
                if ($response->getStatusCode() === 200) {
                    return;
                }
            } catch (GuzzleException) {
                // Server not ready yet
            }

            usleep(10000);
        }

        throw new \RuntimeException('Mock server health check failed');
    }

    public function addStub(Stub $stub): self
    {
        $matchers = [];

        foreach ($stub->getMatchers() as $matcher) {
            $matchers = array_merge($matchers, $matcher->toArray());
        }

        $sequence = $stub->getResponseSequence();
        $response = $stub->getResponseDefinition();

        $payload = [
            'matchers' => $matchers,
            'response' => [
                'status' => $response->getStatus(),
                'headers' => $response->getHeaders(),
                'body' => $response->getBody(),
            ],
            'priority' => $stub->getPriority(),
            'delay' => $stub->getDelay(),
        ];

        if ($sequence !== null) {
            $payload['sequence'] = [
                'responses' => $sequence->toArray(),
                'repeat' => $sequence->shouldRepeat(),
            ];
        }

        $template = $stub->getTemplatedResponse();
        if ($template !== null) {
            $payload['template'] = $template->toArray();
        }

        $fault = $stub->getFault();
        if ($fault !== null) {
            $payload['fault'] = $fault->toArray();
        }

        try {
            $httpResponse = $this->adminClient->post('/__admin/mappings', [
                'json' => $payload,
            ]);

            $data = json_decode((string) $httpResponse->getBody(), true);
            if (isset($data['id'])) {
                $stub->setRemoteId((int) $data['id']);
            }
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to add stub: ' . $e->getMessage(), 0, $e);
        }

        $this->localStubs[] = $stub;

        return $this;
    }

    public function reset(): self
    {
        try {
            $this->adminClient->delete('/__admin/mappings');
            $this->adminClient->delete('/__admin/requests');
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to reset server: ' . $e->getMessage(), 0, $e);
        }

        $this->localStubs = [];

        return $this;
    }

    public function shutdown(): void
    {
        if ($this->adminClient !== null) {
            try {
                $this->adminClient->post('/__admin/shutdown');
            } catch (GuzzleException) {
                // Server might already be down
            }
        }

        if ($this->pipes !== null) {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $this->pipes = null;
        }

        if ($this->process !== null) {
            $startTime = microtime(true);
            while (microtime(true) - $startTime < 2.0) {
                $status = proc_get_status($this->process);
                if (!$status['running']) {
                    break;
                }
                usleep(10000);
            }

            proc_close($this->process);
            $this->process = null;
        }

        $this->adminClient = null;
    }

    public function uri(): string
    {
        return "http://{$this->host}:{$this->port}";
    }

    public function url(string $path): string
    {
        return $this->uri() . '/' . ltrim($path, '/');
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    /**
     * @return array<int, array{method: string, path: string, query: string, headers: array<string, string[]>, body: string}>
     */
    public function getRecordedRequests(): array
    {
        try {
            $response = $this->adminClient->get('/__admin/requests');
            $data = json_decode((string) $response->getBody(), true);

            return $data['requests'] ?? [];
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to get recorded requests: ' . $e->getMessage(), 0, $e);
        }
    }

    public function getRequestCount(): int
    {
        return count($this->getRecordedRequests());
    }

    /**
     * @return Stub[]
     */
    public function getStubs(): array
    {
        return $this->localStubs;
    }

    /**
     * Verify a stub was called the expected number of times.
     *
     * @throws \RuntimeException If verification fails
     */
    public function verify(Stub $stub, int $expectedCalls): void
    {
        $remoteId = $stub->getRemoteId();
        if ($remoteId === null) {
            throw new \RuntimeException('Cannot verify stub that was not mounted');
        }

        try {
            $response = $this->adminClient->get("/__admin/mappings/{$remoteId}/calls");
            $data = json_decode((string) $response->getBody(), true);
            $actualCalls = $data['callCount'] ?? 0;

            if ($actualCalls !== $expectedCalls) {
                throw new \RuntimeException(
                    "Expected stub to be called {$expectedCalls} times, but was called {$actualCalls} times"
                );
            }
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to verify stub: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Assert that a stub was called at least once.
     *
     * @throws \RuntimeException If stub was never called
     */
    public function assertCalled(Stub $stub): void
    {
        $remoteId = $stub->getRemoteId();
        if ($remoteId === null) {
            throw new \RuntimeException('Cannot verify stub that was not mounted');
        }

        try {
            $response = $this->adminClient->get("/__admin/mappings/{$remoteId}/calls");
            $data = json_decode((string) $response->getBody(), true);
            $actualCalls = $data['callCount'] ?? 0;

            if ($actualCalls === 0) {
                throw new \RuntimeException('Expected stub to be called at least once, but was never called');
            }
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to verify stub: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Assert that a stub was never called.
     *
     * @throws \RuntimeException If stub was called
     */
    public function assertNotCalled(Stub $stub): void
    {
        $remoteId = $stub->getRemoteId();
        if ($remoteId === null) {
            throw new \RuntimeException('Cannot verify stub that was not mounted');
        }

        try {
            $response = $this->adminClient->get("/__admin/mappings/{$remoteId}/calls");
            $data = json_decode((string) $response->getBody(), true);
            $actualCalls = $data['callCount'] ?? 0;

            if ($actualCalls > 0) {
                throw new \RuntimeException(
                    "Expected stub to never be called, but was called {$actualCalls} times"
                );
            }
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to verify stub: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Configure multiple stubs at once.
     *
     * @param array<Mock|Stub> $mocks Array of Mock or Stub objects
     * @return self
     */
    public function configure(array $mocks): self
    {
        $payloads = [];

        foreach ($mocks as $mock) {
            $stub = $mock instanceof Mock ? $mock->build() : $mock;
            $payloads[] = $this->buildStubPayload($stub);
        }

        try {
            $httpResponse = $this->adminClient->post('/__admin/mappings/bulk', [
                'json' => ['mappings' => $payloads],
            ]);

            $data = json_decode((string) $httpResponse->getBody(), true);

            if (isset($data['ids']) && is_array($data['ids'])) {
                foreach ($mocks as $index => $mock) {
                    $stub = $mock instanceof Mock ? $mock->build() : $mock;
                    if (isset($data['ids'][$index])) {
                        $stub->setRemoteId((int) $data['ids'][$index]);
                    }
                    $this->localStubs[] = $stub;
                }
            }
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to configure stubs: ' . $e->getMessage(), 0, $e);
        }

        return $this;
    }

    /**
     * Apply a pre-configured scenario.
     */
    public function applyScenario(Scenario $scenario): self
    {
        return $this->configure($scenario->getStubs());
    }

    /**
     * Register a state machine for stateful mock scenarios.
     *
     * Example:
     *   $scenario = StateMachine::create('order-flow')
     *       ->initialState('empty')
     *       ->when('empty')
     *           ->on(Mock::post('/cart/add'))
     *           ->respondJson(['success' => true])
     *           ->transitionTo('has-items')
     *       ->when('has-items')
     *           ->on(Mock::post('/checkout'))
     *           ->respondJson(['orderId' => '123'])
     *           ->transitionTo('ordered');
     *
     *   $server->addStateMachine($scenario);
     */
    public function addStateMachine(StateMachine $machine): self
    {
        try {
            $this->adminClient->post('/__admin/scenarios', [
                'json' => $machine->toArray(),
            ]);
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to add state machine: ' . $e->getMessage(), 0, $e);
        }

        return $this;
    }

    /**
     * Get the current state of a state machine by name.
     */
    public function getScenarioState(string $name): string
    {
        try {
            $response = $this->adminClient->get("/__admin/scenarios/{$name}/state");
            $data = json_decode((string) $response->getBody(), true);

            return $data['state'] ?? 'unknown';
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to get scenario state: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Set the state of a state machine (useful for test setup).
     */
    public function setScenarioState(string $name, string $state): self
    {
        try {
            $this->adminClient->put("/__admin/scenarios/{$name}/state", [
                'json' => ['state' => $state],
            ]);
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to set scenario state: ' . $e->getMessage(), 0, $e);
        }

        return $this;
    }

    /**
     * Reset a state machine to its initial state.
     */
    public function resetScenario(string $name): self
    {
        try {
            $this->adminClient->post("/__admin/scenarios/{$name}/reset");
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to reset scenario: ' . $e->getMessage(), 0, $e);
        }

        return $this;
    }

    /**
     * Reset all state machines to their initial states.
     */
    public function resetAllScenarios(): self
    {
        try {
            $this->adminClient->post('/__admin/scenarios/reset');
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Failed to reset scenarios: ' . $e->getMessage(), 0, $e);
        }

        return $this;
    }

    /**
     * Load stubs configuration from a JSON file.
     *
     * JSON format:
     * {
     *   "stubs": [
     *     {
     *       "method": "GET",
     *       "path": "/api/users",
     *       "response": { "status": 200, "body": "{\"users\": []}" }
     *     }
     *   ]
     * }
     */
    public function loadFromJson(string $filePath): self
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("Configuration file not found: {$filePath}");
        }

        $content = file_get_contents($filePath);
        $data = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON in configuration file: ' . json_last_error_msg());
        }

        return $this->loadFromArray($data);
    }

    /**
     * Load stubs configuration from a YAML file.
     * Requires: composer require symfony/yaml
     */
    public function loadFromYaml(string $filePath): self
    {
        if (!class_exists(\Symfony\Component\Yaml\Yaml::class)) {
            throw new \RuntimeException(
                'YAML support requires symfony/yaml. Install it with: composer require symfony/yaml'
            );
        }

        if (!file_exists($filePath)) {
            throw new \RuntimeException("Configuration file not found: {$filePath}");
        }

        $content = file_get_contents($filePath);
        $data = \Symfony\Component\Yaml\Yaml::parse($content);

        if (!is_array($data)) {
            throw new \RuntimeException('Invalid YAML configuration file');
        }

        return $this->loadFromArray($data);
    }

    /**
     * Load stubs configuration from a TOML file.
     * Requires: composer require yosymfony/toml
     */
    public function loadFromToml(string $filePath): self
    {
        if (!class_exists(\Yosymfony\Toml\Toml::class)) {
            throw new \RuntimeException(
                'TOML support requires yosymfony/toml. Install it with: composer require yosymfony/toml'
            );
        }

        if (!file_exists($filePath)) {
            throw new \RuntimeException("Configuration file not found: {$filePath}");
        }

        $data = \Yosymfony\Toml\Toml::parseFile($filePath);

        if (!is_array($data)) {
            throw new \RuntimeException('Invalid TOML configuration file');
        }

        return $this->loadFromArray($data);
    }

    /**
     * Load stubs configuration from a file, auto-detecting format by extension.
     * Supported: .json, .php, .yaml, .yml, .toml
     */
    public function loadFromFile(string $filePath): self
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("Configuration file not found: {$filePath}");
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'json' => $this->loadFromJson($filePath),
            'php' => $this->loadFromPhp($filePath),
            'yaml', 'yml' => $this->loadFromYaml($filePath),
            'toml' => $this->loadFromToml($filePath),
            default => throw new \RuntimeException(
                "Unsupported configuration file format: .{$extension}. Supported: .json, .php, .yaml, .yml, .toml"
            ),
        };
    }

    /**
     * Load stubs configuration from a PHP file that returns an array.
     *
     * PHP file should return:
     * return [
     *     'stubs' => [
     *         ['method' => 'GET', 'path' => '/api/users', 'response' => ['body' => '[]']],
     *     ]
     * ];
     */
    public function loadFromPhp(string $filePath): self
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("Configuration file not found: {$filePath}");
        }

        $data = require $filePath;

        if (!is_array($data)) {
            throw new \RuntimeException('PHP configuration file must return an array');
        }

        return $this->loadFromArray($data);
    }

    /**
     * Load stubs configuration from an array.
     *
     * @param array{stubs?: array<int, array{method?: string, path?: string, pathRegex?: string, headers?: array<string, string>, queryParams?: array<string, string>, body?: array{type: string, value: mixed}, response?: array{status?: int, headers?: array<string, string>, body?: string}, delay?: int, priority?: int}>} $data
     */
    public function loadFromArray(array $data): self
    {
        $stubs = $data['stubs'] ?? [];
        $mocks = [];

        foreach ($stubs as $stubConfig) {
            $mock = $this->createMockFromConfig($stubConfig);
            $mocks[] = $mock;
        }

        if (!empty($mocks)) {
            $this->configure($mocks);
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createMockFromConfig(array $config): Mock
    {
        $method = strtoupper($config['method'] ?? 'GET');
        $path = $config['path'] ?? null;
        $pathRegex = $config['pathRegex'] ?? null;

        if ($pathRegex !== null) {
            $mock = Mock::given(new Matcher\MethodMatcher($method))
                ->and(Matcher\PathMatcher::pattern($pathRegex));
        } elseif ($path !== null) {
            $mock = match ($method) {
                'GET' => Mock::get($path),
                'POST' => Mock::post($path),
                'PUT' => Mock::put($path),
                'DELETE' => Mock::delete($path),
                'PATCH' => Mock::patch($path),
                default => Mock::given(new Matcher\MethodMatcher($method))
                    ->and(Matcher\PathMatcher::exact($path)),
            };
        } else {
            $mock = Mock::any();
        }

        if (isset($config['headers'])) {
            foreach ($config['headers'] as $name => $value) {
                $mock->withHeader($name, $value);
            }
        }

        if (isset($config['queryParams'])) {
            foreach ($config['queryParams'] as $name => $value) {
                $mock->and(Matcher\QueryParamMatcher::equals($name, $value));
            }
        }

        if (isset($config['body'])) {
            $bodyConfig = $config['body'];
            $mock->and(match ($bodyConfig['type'] ?? 'exact') {
                'exact' => Matcher\BodyMatcher::exact($bodyConfig['value'] ?? ''),
                'contains' => Matcher\BodyMatcher::contains($bodyConfig['value'] ?? ''),
                'regex' => Matcher\BodyMatcher::regex($bodyConfig['value'] ?? ''),
                'json' => Matcher\BodyMatcher::json($bodyConfig['value'] ?? []),
                default => Matcher\BodyMatcher::exact($bodyConfig['value'] ?? ''),
            });
        }

        $response = $config['response'] ?? [];
        $status = $response['status'] ?? 200;
        $headers = $response['headers'] ?? ['Content-Type' => 'application/json'];
        $body = $response['body'] ?? '';

        $mock->respondWith(new Response($status, $headers, $body));

        if (isset($config['delay'])) {
            $mock->withDelay($config['delay']);
        }

        if (isset($config['priority'])) {
            $mock->withPriority($config['priority']);
        }

        return $mock;
    }

    /**
     * Build payload for a stub to send to the server.
     *
     * @return array<string, mixed>
     */
    private function buildStubPayload(Stub $stub): array
    {
        $matchers = [];

        foreach ($stub->getMatchers() as $matcher) {
            $matchers = array_merge($matchers, $matcher->toArray());
        }

        $sequence = $stub->getResponseSequence();
        $response = $stub->getResponseDefinition();

        $payload = [
            'matchers' => $matchers,
            'response' => [
                'status' => $response->getStatus(),
                'headers' => $response->getHeaders(),
                'body' => $response->getBody(),
            ],
            'priority' => $stub->getPriority(),
            'delay' => $stub->getDelay(),
        ];

        if ($sequence !== null) {
            $payload['sequence'] = [
                'responses' => $sequence->toArray(),
                'repeat' => $sequence->shouldRepeat(),
            ];
        }

        $template = $stub->getTemplatedResponse();
        if ($template !== null) {
            $payload['template'] = $template->toArray();
        }

        $fault = $stub->getFault();
        if ($fault !== null) {
            $payload['fault'] = $fault->toArray();
        }

        return $payload;
    }
}
