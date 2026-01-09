<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Server;

use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\Loop;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Promise\Promise;
use React\Socket\SocketServer;

/**
 * This script runs as a standalone subprocess.
 * It handles HTTP requests and manages stubs via an admin API.
 */
class ServerProcess
{
    /** @var array<int, array{matchers: array<string, mixed>, response: array{status: int, headers: array<string, string>, body: string}, priority: int, callCount: int, delay: int, sequence: ?array{responses: array<int, array{status: int, headers: array<string, string>, body: string}>, repeat: bool}, template: ?array{status: int, headers: array<string, string>, bodyTemplate: string}, fault: ?array{type: string, config: array<string, mixed>}}> */
    private array $stubs = [];

    /** @var array<int, array{method: string, path: string, query: string, headers: array<string, string[]>, body: string}> */
    private array $requests = [];

    private int $stubIdCounter = 0;

    /** @var array{enabled: bool, targetUrl: ?string, recordRequests: bool} */
    private array $proxyConfig = [
        'enabled' => false,
        'targetUrl' => null,
        'recordRequests' => false,
    ];

    /** @var array<int, array{request: array<string, mixed>, response: array<string, mixed>}> */
    private array $proxyRecordings = [];

    /** @var array<string, array{name: string, initialState: string, currentState: string, states: array<string, array{state: string, transitions: array<int, array{matchers: array<string, mixed>, response: array{status: int, headers: array<string, string>, body: string}|null, nextState: string|null}>}>}> */
    private array $scenarios = [];

    public function run(string $host, int $port): void
    {
        $server = new HttpServer(function (ServerRequestInterface $request) {
            return $this->handleRequest($request);
        });

        $socket = new SocketServer("{$host}:{$port}");
        $server->listen($socket);

        $address = $socket->getAddress();
        echo "SERVERMOCK_READY:{$address}\n";

        Loop::get()->run();
    }

    private function handleRequest(ServerRequestInterface $request): Response|Promise
    {
        $path = $request->getUri()->getPath();

        if (str_starts_with($path, '/__admin')) {
            return $this->handleAdminRequest($request);
        }

        return $this->handleMockedRequest($request);
    }

    private function handleAdminRequest(ServerRequestInterface $request): Response
    {
        $path = $request->getUri()->getPath();
        $method = $request->getMethod();

        if ($path === '/__admin/mappings' && $method === 'POST') {
            return $this->addMapping($request);
        }

        if ($path === '/__admin/mappings/bulk' && $method === 'POST') {
            return $this->addBulkMappings($request);
        }

        if ($path === '/__admin/mappings' && $method === 'GET') {
            return $this->getMappings();
        }

        if ($path === '/__admin/mappings' && $method === 'DELETE') {
            return $this->deleteAllMappings();
        }

        if (preg_match('#^/__admin/mappings/(\d+)$#', $path, $matches) && $method === 'DELETE') {
            return $this->deleteMapping((int) $matches[1]);
        }

        if (preg_match('#^/__admin/mappings/(\d+)/calls$#', $path, $matches) && $method === 'GET') {
            return $this->getStubCalls((int) $matches[1]);
        }

        if ($path === '/__admin/requests' && $method === 'GET') {
            return $this->getRequests();
        }

        if ($path === '/__admin/requests' && $method === 'DELETE') {
            return $this->deleteRequests();
        }

        if ($path === '/__admin/shutdown' && $method === 'POST') {
            Loop::get()->addTimer(0.1, function () {
                Loop::get()->stop();
            });

            return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'shutting_down']));
        }

        if ($path === '/__admin/health' && $method === 'GET') {
            return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'ok']));
        }

        if ($path === '/__admin/proxy' && $method === 'POST') {
            return $this->configureProxy($request);
        }

        if ($path === '/__admin/proxy/recordings' && $method === 'GET') {
            return $this->getProxyRecordings();
        }

        if ($path === '/__admin/proxy/recordings' && $method === 'DELETE') {
            return $this->clearProxyRecordings();
        }

        if ($path === '/__admin/scenarios' && $method === 'POST') {
            return $this->addScenario($request);
        }

        if ($path === '/__admin/scenarios/reset' && $method === 'POST') {
            return $this->resetAllScenarios();
        }

        if (preg_match('#^/__admin/scenarios/([^/]+)/state$#', $path, $matches)) {
            if ($method === 'GET') {
                return $this->getScenarioState($matches[1]);
            }
            if ($method === 'PUT') {
                return $this->setScenarioState($matches[1], $request);
            }
        }

        if (preg_match('#^/__admin/scenarios/([^/]+)/reset$#', $path, $matches) && $method === 'POST') {
            return $this->resetScenario($matches[1]);
        }

        return new Response(404, ['Content-Type' => 'application/json'], json_encode(['error' => 'Unknown admin endpoint']));
    }

    private function addMapping(ServerRequestInterface $request): Response
    {
        $body = (string) $request->getBody();
        $data = json_decode($body, true);

        if (!is_array($data)) {
            return new Response(400, ['Content-Type' => 'application/json'], json_encode(['error' => 'Invalid JSON']));
        }

        $id = $this->stubIdCounter++;

        $this->stubs[$id] = [
            'matchers' => $data['matchers'] ?? [],
            'response' => [
                'status' => $data['response']['status'] ?? 200,
                'headers' => $data['response']['headers'] ?? [],
                'body' => $data['response']['body'] ?? '',
            ],
            'priority' => $data['priority'] ?? 0,
            'callCount' => 0,
            'delay' => $data['delay'] ?? 0,
            'sequence' => $data['sequence'] ?? null,
            'template' => $data['template'] ?? null,
            'fault' => $data['fault'] ?? null,
        ];

        return new Response(201, ['Content-Type' => 'application/json'], json_encode(['id' => $id]));
    }

    private function addBulkMappings(ServerRequestInterface $request): Response
    {
        $body = (string) $request->getBody();
        $data = json_decode($body, true);

        if (!is_array($data) || !isset($data['mappings'])) {
            return new Response(400, ['Content-Type' => 'application/json'], json_encode(['error' => 'Invalid JSON or missing mappings']));
        }

        $ids = [];

        foreach ($data['mappings'] as $mapping) {
            $id = $this->stubIdCounter++;

            $this->stubs[$id] = [
                'matchers' => $mapping['matchers'] ?? [],
                'response' => [
                    'status' => $mapping['response']['status'] ?? 200,
                    'headers' => $mapping['response']['headers'] ?? [],
                    'body' => $mapping['response']['body'] ?? '',
                ],
                'priority' => $mapping['priority'] ?? 0,
                'callCount' => 0,
                'delay' => $mapping['delay'] ?? 0,
                'sequence' => $mapping['sequence'] ?? null,
                'template' => $mapping['template'] ?? null,
                'fault' => $mapping['fault'] ?? null,
            ];

            $ids[] = $id;
        }

        return new Response(201, ['Content-Type' => 'application/json'], json_encode(['ids' => $ids, 'count' => count($ids)]));
    }

    private function getMappings(): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['mappings' => $this->stubs]));
    }

    private function deleteAllMappings(): Response
    {
        $this->stubs = [];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'cleared']));
    }

    private function deleteMapping(int $id): Response
    {
        if (!isset($this->stubs[$id])) {
            return new Response(404, ['Content-Type' => 'application/json'], json_encode(['error' => 'Mapping not found']));
        }

        unset($this->stubs[$id]);

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'deleted']));
    }

    private function getStubCalls(int $id): Response
    {
        if (!isset($this->stubs[$id])) {
            return new Response(404, ['Content-Type' => 'application/json'], json_encode(['error' => 'Mapping not found']));
        }

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'callCount' => $this->stubs[$id]['callCount'],
        ]));
    }

    private function getRequests(): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['requests' => $this->requests]));
    }

    private function deleteRequests(): Response
    {
        $this->requests = [];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'cleared']));
    }

    private function configureProxy(ServerRequestInterface $request): Response
    {
        $body = (string) $request->getBody();
        $data = json_decode($body, true);

        if (!is_array($data)) {
            return new Response(400, ['Content-Type' => 'application/json'], json_encode(['error' => 'Invalid JSON']));
        }

        $this->proxyConfig = [
            'enabled' => $data['enabled'] ?? false,
            'targetUrl' => $data['targetUrl'] ?? null,
            'recordRequests' => $data['recordRequests'] ?? false,
        ];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'configured']));
    }

    private function getProxyRecordings(): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['recordings' => $this->proxyRecordings]));
    }

    private function clearProxyRecordings(): Response
    {
        $this->proxyRecordings = [];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'cleared']));
    }

    private function addScenario(ServerRequestInterface $request): Response
    {
        $body = (string) $request->getBody();
        $data = json_decode($body, true);

        if (!is_array($data) || !isset($data['name'])) {
            return new Response(400, ['Content-Type' => 'application/json'], json_encode(['error' => 'Invalid scenario data']));
        }

        $name = $data['name'];
        $this->scenarios[$name] = [
            'name' => $name,
            'initialState' => $data['initialState'] ?? 'started',
            'currentState' => $data['currentState'] ?? $data['initialState'] ?? 'started',
            'states' => $data['states'] ?? [],
        ];

        return new Response(201, ['Content-Type' => 'application/json'], json_encode(['name' => $name]));
    }

    private function getScenarioState(string $name): Response
    {
        if (!isset($this->scenarios[$name])) {
            return new Response(404, ['Content-Type' => 'application/json'], json_encode(['error' => 'Scenario not found']));
        }

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'name' => $name,
            'state' => $this->scenarios[$name]['currentState'],
        ]));
    }

    private function setScenarioState(string $name, ServerRequestInterface $request): Response
    {
        if (!isset($this->scenarios[$name])) {
            return new Response(404, ['Content-Type' => 'application/json'], json_encode(['error' => 'Scenario not found']));
        }

        $body = (string) $request->getBody();
        $data = json_decode($body, true);

        if (!is_array($data) || !isset($data['state'])) {
            return new Response(400, ['Content-Type' => 'application/json'], json_encode(['error' => 'Invalid state data']));
        }

        $this->scenarios[$name]['currentState'] = $data['state'];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'name' => $name,
            'state' => $data['state'],
        ]));
    }

    private function resetScenario(string $name): Response
    {
        if (!isset($this->scenarios[$name])) {
            return new Response(404, ['Content-Type' => 'application/json'], json_encode(['error' => 'Scenario not found']));
        }

        $this->scenarios[$name]['currentState'] = $this->scenarios[$name]['initialState'];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'name' => $name,
            'state' => $this->scenarios[$name]['currentState'],
        ]));
    }

    private function resetAllScenarios(): Response
    {
        foreach ($this->scenarios as $name => $scenario) {
            $this->scenarios[$name]['currentState'] = $scenario['initialState'];
        }

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['status' => 'all_reset']));
    }

    /**
     * Match request against all registered scenarios.
     */
    private function matchScenarios(ServerRequestInterface $request): ?Response
    {
        foreach ($this->scenarios as $name => &$scenario) {
            $currentState = $scenario['currentState'];
            $stateDefinition = $scenario['states'][$currentState] ?? null;

            if ($stateDefinition === null) {
                continue;
            }

            $transitions = $stateDefinition['transitions'] ?? [];

            foreach ($transitions as $transition) {
                $matchers = $transition['matchers'] ?? [];

                if ($this->matchesStub($request, $matchers)) {
                    $responseData = $transition['response'];

                    if ($responseData !== null) {
                        $nextState = $transition['nextState'];
                        if ($nextState !== null) {
                            $this->scenarios[$name]['currentState'] = $nextState;
                        }

                        return new Response(
                            $responseData['status'] ?? 200,
                            $responseData['headers'] ?? ['Content-Type' => 'application/json'],
                            $responseData['body'] ?? ''
                        );
                    }
                }
            }
        }
        unset($scenario);

        return null;
    }

    private function handleMockedRequest(ServerRequestInterface $request): Response|Promise
    {
        $requestData = [
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
            'query' => $request->getUri()->getQuery(),
            'headers' => $request->getHeaders(),
            'body' => (string) $request->getBody(),
        ];

        $this->requests[] = $requestData;

        $scenarioResponse = $this->matchScenarios($request);
        if ($scenarioResponse !== null) {
            return $scenarioResponse;
        }

        $sortedStubs = $this->stubs;
        uasort($sortedStubs, fn (array $a, array $b) => $b['priority'] <=> $a['priority']);

        foreach ($sortedStubs as $id => &$stub) {
            if ($this->matchesStub($request, $stub['matchers'])) {
                $stub['callCount']++;
                $this->stubs[$id] = $stub;

                $fault = $stub['fault'] ?? null;
                if ($fault !== null) {
                    $faultResponse = $this->applyFault($fault, $stub, $request);
                    if ($faultResponse !== null) {
                        return $faultResponse;
                    }
                }

                $responseData = $this->getResponseForStub($stub, $request);
                $response = new Response(
                    $responseData['status'],
                    $responseData['headers'],
                    $responseData['body']
                );

                $delay = $stub['delay'] ?? 0;
                $faultDelay = $this->getFaultDelay($fault);
                $totalDelay = $delay + $faultDelay;

                if ($totalDelay > 0) {
                    return new Promise(function ($resolve) use ($response, $totalDelay) {
                        Loop::get()->addTimer($totalDelay / 1000, function () use ($resolve, $response) {
                            $resolve($response);
                        });
                    });
                }

                return $response;
            }
        }
        unset($stub);

        if ($this->proxyConfig['enabled'] && $this->proxyConfig['targetUrl'] !== null) {
            return $this->forwardToProxy($request, $requestData);
        }

        $nearMisses = $this->getNearMisses($request);

        return new Response(
            404,
            ['Content-Type' => 'application/json'],
            json_encode([
                'error' => 'No stub matched',
                'request' => [
                    'method' => $request->getMethod(),
                    'path' => $request->getUri()->getPath(),
                    'query' => $request->getUri()->getQuery(),
                    'headers' => array_map(fn (array $v) => $v[0] ?? '', $request->getHeaders()),
                    'bodyPreview' => substr((string) $request->getBody(), 0, 200),
                ],
                'stubs_checked' => count($this->stubs),
                'scenarios_checked' => count($this->scenarios),
                'near_misses' => $nearMisses,
            ], JSON_PRETTY_PRINT)
        );
    }

    /**
     * Get information about stubs that almost matched (for debugging).
     *
     * @return array<int, array{stub_id: int, matchers: array<string, mixed>, failed_matchers: array<string, string>}>
     */
    private function getNearMisses(ServerRequestInterface $request): array
    {
        $nearMisses = [];

        foreach ($this->stubs as $id => $stub) {
            $matchers = $stub['matchers'];
            $failedMatchers = [];
            $passedCount = 0;

            foreach ($matchers as $type => $value) {
                if ($this->matchesSingle($request, $type, $value)) {
                    $passedCount++;
                } else {
                    $failedMatchers[$type] = $this->describeMatcherFailure($request, $type, $value);
                }
            }

            if ($passedCount > 0 && count($failedMatchers) > 0) {
                $nearMisses[] = [
                    'stub_id' => $id,
                    'passed' => $passedCount,
                    'failed' => count($failedMatchers),
                    'matchers' => $this->describeMatchers($matchers),
                    'failed_matchers' => $failedMatchers,
                ];
            }
        }

        usort($nearMisses, fn (array $a, array $b) => $b['passed'] <=> $a['passed']);

        return array_slice($nearMisses, 0, 3);
    }

    /**
     * Describe matchers for error messages.
     *
     * @param array<string, mixed> $matchers
     * @return array<string, string>
     */
    private function describeMatchers(array $matchers): array
    {
        $descriptions = [];

        foreach ($matchers as $type => $value) {
            $descriptions[$type] = match ($type) {
                'method' => "Method must be {$value}",
                'path' => "Path must equal '{$value}'",
                'pathPrefix' => "Path must start with '{$value}'",
                'pathRegex' => "Path must match pattern '{$value}'",
                'header' => sprintf(
                    "Header '%s' %s",
                    $value['name'] ?? '?',
                    isset($value['value']) ? "must equal '{$value['value']}'" : 'must exist'
                ),
                'queryParam' => sprintf(
                    "Query param '%s' %s",
                    $value['name'] ?? '?',
                    isset($value['value']) ? "must equal '{$value['value']}'" : 'must exist'
                ),
                'body' => sprintf("Body must match (%s)", $value['type'] ?? 'exact'),
                'graphql' => sprintf("GraphQL %s", $value['type'] ?? 'match'),
                default => "Unknown matcher: {$type}",
            };
        }

        return $descriptions;
    }

    /**
     * Describe why a matcher failed.
     */
    private function describeMatcherFailure(ServerRequestInterface $request, string $type, mixed $value): string
    {
        return match ($type) {
            'method' => sprintf(
                "Expected '%s', got '%s'",
                $value,
                $request->getMethod()
            ),
            'path' => sprintf(
                "Expected '%s', got '%s'",
                $value,
                $request->getUri()->getPath()
            ),
            'pathPrefix' => sprintf(
                "Path '%s' does not start with '%s'",
                $request->getUri()->getPath(),
                $value
            ),
            'pathRegex' => sprintf(
                "Path '%s' does not match pattern '%s'",
                $request->getUri()->getPath(),
                $value
            ),
            'header' => is_array($value) ? sprintf(
                "Header '%s': expected '%s', got '%s'",
                $value['name'] ?? '?',
                $value['value'] ?? '(exists)',
                $request->getHeaderLine($value['name'] ?? '') ?: '(not present)'
            ) : 'Invalid header matcher',
            'queryParam' => is_array($value) ? sprintf(
                "Query param '%s': expected '%s', got '%s'",
                $value['name'] ?? '?',
                $value['value'] ?? '(exists)',
                $request->getQueryParams()[$value['name'] ?? ''] ?? '(not present)'
            ) : 'Invalid query param matcher',
            'body' => sprintf(
                "Body did not match (%s). Body preview: %s",
                is_array($value) ? ($value['type'] ?? 'exact') : 'unknown',
                substr((string) $request->getBody(), 0, 100)
            ),
            'graphql' => 'GraphQL matcher failed',
            default => 'Matcher failed',
        };
    }

    /**
     * @param array<string, mixed> $requestData
     */
    private function forwardToProxy(ServerRequestInterface $request, array $requestData): Response
    {
        $targetUrl = $this->proxyConfig['targetUrl'];
        $path = $request->getUri()->getPath();
        $query = $request->getUri()->getQuery();
        $url = $targetUrl . $path . ($query ? '?' . $query : '');

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $request->getMethod());
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            if (strtolower($name) === 'host') {
                continue;
            }
            $headers[] = $name . ': ' . implode(', ', $values);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $body = (string) $request->getBody();
        if ($body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if ($response === false) {
            return new Response(502, ['Content-Type' => 'application/json'], json_encode(['error' => 'Proxy request failed']));
        }

        $responseHeaders = substr($response, 0, $headerSize);
        $responseBody = substr($response, $headerSize);

        $parsedHeaders = $this->parseHeaders($responseHeaders);

        if ($this->proxyConfig['recordRequests']) {
            $this->proxyRecordings[] = [
                'request' => $requestData,
                'response' => [
                    'status' => $httpCode,
                    'headers' => $parsedHeaders,
                    'body' => $responseBody,
                ],
            ];
        }

        return new Response($httpCode, $parsedHeaders, $responseBody);
    }

    /**
     * @return array<string, string>
     */
    private function parseHeaders(string $headerString): array
    {
        $headers = [];
        $lines = explode("\r\n", $headerString);

        foreach ($lines as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $name = trim($name);
                $value = trim($value);

                if (strtolower($name) !== 'transfer-encoding') {
                    $headers[$name] = $value;
                }
            }
        }

        return $headers;
    }

    /**
     * @param array{response: array{status: int, headers: array<string, string>, body: string}, callCount: int, sequence: ?array{responses: array<int, array{status: int, headers: array<string, string>, body: string}>, repeat: bool}, template: ?array{status: int, headers: array<string, string>, bodyTemplate: string}} $stub
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function getResponseForStub(array $stub, ServerRequestInterface $request): array
    {
        if ($stub['sequence'] !== null) {
            $responses = $stub['sequence']['responses'];
            $index = $stub['callCount'] - 1;

            if ($index < count($responses)) {
                return $responses[$index];
            }

            if ($stub['sequence']['repeat'] && count($responses) > 0) {
                return $responses[$index % count($responses)];
            }

            return $responses[count($responses) - 1] ?? $stub['response'];
        }

        if (isset($stub['template']) && $stub['template'] !== null) {
            return $this->renderTemplatedResponse($stub['template'], $request);
        }

        return $stub['response'];
    }

    /**
     * @param array{status: int, headers: array<string, string>, bodyTemplate: string} $template
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function renderTemplatedResponse(array $template, ServerRequestInterface $request): array
    {
        $context = [
            'request' => [
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
                'query' => $request->getUri()->getQuery(),
                'body' => (string) $request->getBody(),
                'headers' => [],
                'queryParams' => $request->getQueryParams(),
            ],
        ];

        foreach ($request->getHeaders() as $name => $values) {
            $context['request']['headers'][$name] = $values;
        }

        $body = $this->renderTemplate($template['bodyTemplate'], $context);

        $headers = [];
        foreach ($template['headers'] as $name => $value) {
            $headers[$name] = $this->renderTemplate($value, $context);
        }

        return [
            'status' => $template['status'],
            'headers' => $headers,
            'body' => $body,
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderTemplate(string $template, array $context): string
    {
        return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($matches) use ($context) {
            $key = trim($matches[1]);

            return $this->resolveVariable($key, $context);
        }, $template) ?? $template;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveVariable(string $key, array $context): string
    {
        if ($key === 'now') {
            return (string) time();
        }

        if ($key === 'nowIso') {
            return date('c');
        }

        if ($key === 'randomInt') {
            return (string) random_int(1, 1000000);
        }

        if ($key === 'uuid') {
            return sprintf(
                '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0x0fff) | 0x4000,
                random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0xffff)
            );
        }

        if (str_starts_with($key, 'request.')) {
            return $this->resolveRequestVariable(substr($key, 8), $context);
        }

        return $this->getNestedValue($context, $key) ?? '';
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveRequestVariable(string $key, array $context): string
    {
        $request = $context['request'] ?? [];

        if ($key === 'path') {
            return $request['path'] ?? '';
        }

        if ($key === 'method') {
            return $request['method'] ?? '';
        }

        if ($key === 'body') {
            return $request['body'] ?? '';
        }

        if ($key === 'query') {
            return $request['query'] ?? '';
        }

        if (str_starts_with($key, 'query.')) {
            $param = substr($key, 6);
            $queryParams = $request['queryParams'] ?? [];

            return (string) ($queryParams[$param] ?? '');
        }

        if (str_starts_with($key, 'header.')) {
            $header = substr($key, 7);
            $headers = $request['headers'] ?? [];

            return (string) ($headers[$header][0] ?? '');
        }

        if (str_starts_with($key, 'jsonBody.')) {
            $path = substr($key, 9);
            $body = $request['body'] ?? '';
            $jsonBody = json_decode($body, true);

            if (is_array($jsonBody)) {
                return (string) ($this->getNestedValue($jsonBody, $path) ?? '');
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function getNestedValue(array $data, string $path): mixed
    {
        $keys = explode('.', $path);
        $current = $data;

        foreach ($keys as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                return null;
            }
            $current = $current[$key];
        }

        if (is_array($current)) {
            return json_encode($current);
        }

        return $current;
    }

    /**
     * @param array<string, mixed> $matchers
     */
    private function matchesStub(ServerRequestInterface $request, array $matchers): bool
    {
        foreach ($matchers as $type => $value) {
            if (!$this->matchesSingle($request, $type, $value)) {
                return false;
            }
        }

        return true;
    }

    private function matchesSingle(ServerRequestInterface $request, string $type, mixed $value): bool
    {
        return match ($type) {
            'method' => strtoupper($request->getMethod()) === strtoupper((string) $value),
            'path' => $request->getUri()->getPath() === $value,
            'pathPrefix' => str_starts_with($request->getUri()->getPath(), (string) $value),
            'pathRegex' => (bool) preg_match((string) $value, $request->getUri()->getPath()),
            'header' => $this->matchesHeader($request, $value),
            'queryParam' => $this->matchesQueryParam($request, $value),
            'body' => $this->matchesBody($request, $value),
            'graphql' => $this->matchesGraphQL($request, $value),
            default => true,
        };
    }

    private function matchesGraphQL(ServerRequestInterface $request, mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        $body = (string) $request->getBody();
        $jsonBody = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($jsonBody)) {
            return false;
        }

        $type = $value['type'] ?? '';

        return match ($type) {
            'operationName' => ($jsonBody['operationName'] ?? null) === ($value['value'] ?? null),
            'operationType' => $this->matchesGraphQLOperationType($jsonBody, $value['value'] ?? ''),
            'queryContains' => str_contains($jsonBody['query'] ?? '', $value['value'] ?? ''),
            'variable' => $this->matchesGraphQLVariable($jsonBody, $value['value'] ?? []),
            default => false,
        };
    }

    private function matchesGraphQLOperationType(array $jsonBody, string $expectedType): bool
    {
        $query = $jsonBody['query'] ?? '';

        if ($expectedType === 'query') {
            return str_starts_with(trim($query), 'query ') ||
                   (str_starts_with(trim($query), '{') && !str_starts_with(trim($query), 'mutation '));
        }

        if ($expectedType === 'mutation') {
            return str_starts_with(trim($query), 'mutation ');
        }

        return false;
    }

    /**
     * @param array<string, mixed> $jsonBody
     * @param array<string, mixed> $value
     */
    private function matchesGraphQLVariable(array $jsonBody, array $value): bool
    {
        $variables = $jsonBody['variables'] ?? [];
        $name = $value['name'] ?? '';
        $expectedValue = $value['value'] ?? null;

        if (!array_key_exists($name, $variables)) {
            return false;
        }

        if ($expectedValue === null) {
            return true;
        }

        return $variables[$name] === $expectedValue;
    }

    private function matchesHeader(ServerRequestInterface $request, mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        $name = $value['name'] ?? '';
        $expected = $value['value'] ?? null;

        if (!$request->hasHeader($name)) {
            return false;
        }

        if ($expected === null) {
            return true;
        }

        return $request->getHeaderLine($name) === $expected;
    }

    private function matchesQueryParam(ServerRequestInterface $request, mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        $name = $value['name'] ?? '';
        $expected = $value['value'] ?? null;
        $queryParams = $request->getQueryParams();

        if (!array_key_exists($name, $queryParams)) {
            return false;
        }

        if ($expected === null) {
            return true;
        }

        return $queryParams[$name] === $expected;
    }

    private function matchesBody(ServerRequestInterface $request, mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        $type = $value['type'] ?? '';
        $expected = $value['value'] ?? '';
        $body = (string) $request->getBody();

        return match ($type) {
            'exact' => $body === $expected,
            'contains' => str_contains($body, (string) $expected),
            'regex' => (bool) preg_match((string) $expected, $body),
            'json' => $this->matchesJsonBody($body, $expected),
            'jsonPath' => $this->matchesJsonPath($body, $expected),
            default => false,
        };
    }

    private function matchesJsonBody(string $body, mixed $expected): bool
    {
        if (!is_array($expected)) {
            return false;
        }

        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        return $this->arrayContains($decoded, $expected);
    }

    /**
     * @param array<string|int, mixed> $haystack
     * @param array<string|int, mixed> $needle
     */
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

    private function matchesJsonPath(string $body, mixed $expected): bool
    {
        if (!is_array($expected)) {
            return false;
        }

        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        $path = $expected['path'] ?? '';
        $expectedValue = $expected['value'] ?? null;

        $parts = explode('.', $path);
        $current = $decoded;

        foreach ($parts as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return false;
            }
            $current = $current[$part];
        }

        return $current === $expectedValue;
    }

    /**
     * Apply fault injection and optionally return a fault response.
     *
     * @param array{type: string, config: array<string, mixed>} $fault
     * @param array<string, mixed> $stub
     * @return Response|Promise|null Returns Response if fault triggers, null if normal response should proceed
     */
    private function applyFault(array $fault, array $stub, ServerRequestInterface $request): Response|Promise|null
    {
        $type = $fault['type'];
        $config = $fault['config'] ?? [];

        return match ($type) {
            'random_server_error' => $this->applyRandomServerError($config),
            'random_error' => $this->applyRandomError($config),
            'connection_reset' => $this->applyConnectionReset($config),
            'empty_response' => $this->applyEmptyResponse($config),
            'malformed_json' => $this->applyMalformedJson($config, $stub, $request),
            'timeout' => $this->applyTimeout($config),
            'corrupt_body' => $this->applyCorruptBody($config, $stub, $request),
            'chain' => $this->applyChainedFaults($config, $stub, $request),
            default => null,
        };
    }

    /**
     * Get additional delay from fault configuration.
     *
     * @param array{type: string, config: array<string, mixed>}|null $fault
     */
    private function getFaultDelay(?array $fault): int
    {
        if ($fault === null) {
            return 0;
        }

        $type = $fault['type'];
        $config = $fault['config'] ?? [];

        return match ($type) {
            'fixed_delay' => $config['ms'] ?? 0,
            'random_delay' => random_int($config['minMs'] ?? 0, $config['maxMs'] ?? 0),
            default => 0,
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function applyRandomServerError(array $config): ?Response
    {
        $probability = $config['probability'] ?? 0.5;
        $message = $config['message'] ?? 'Internal Server Error';

        if ($this->shouldTriggerFault($probability)) {
            return new Response(
                500,
                ['Content-Type' => 'application/json'],
                json_encode(['error' => $message])
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function applyRandomError(array $config): ?Response
    {
        $probability = $config['probability'] ?? 0.5;
        $status = $config['status'] ?? 500;
        $message = $config['message'] ?? 'Error';

        if ($this->shouldTriggerFault($probability)) {
            return new Response(
                $status,
                ['Content-Type' => 'application/json'],
                json_encode(['error' => $message])
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function applyConnectionReset(array $config): ?Response
    {
        $probability = $config['probability'] ?? 0.5;

        if ($this->shouldTriggerFault($probability)) {
            return new Response(
                502,
                ['Content-Type' => 'application/json'],
                json_encode(['error' => 'Connection reset by peer'])
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function applyEmptyResponse(array $config): ?Response
    {
        $probability = $config['probability'] ?? 0.5;

        if ($this->shouldTriggerFault($probability)) {
            return new Response(200, [], '');
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $stub
     */
    private function applyMalformedJson(array $config, array $stub, ServerRequestInterface $request): ?Response
    {
        $probability = $config['probability'] ?? 0.5;

        if ($this->shouldTriggerFault($probability)) {
            return new Response(
                200,
                ['Content-Type' => 'application/json'],
                '{malformed json: [}'
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function applyTimeout(array $config): ?Promise
    {
        $probability = $config['probability'] ?? 0.5;
        $delayMs = $config['delayMs'] ?? 30000;

        if ($this->shouldTriggerFault($probability)) {
            return new Promise(function ($resolve) use ($delayMs) {
                Loop::get()->addTimer($delayMs / 1000, function () use ($resolve) {
                    $resolve(new Response(
                        504,
                        ['Content-Type' => 'application/json'],
                        json_encode(['error' => 'Gateway Timeout'])
                    ));
                });
            });
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $stub
     */
    private function applyCorruptBody(array $config, array $stub, ServerRequestInterface $request): ?Response
    {
        $probability = $config['probability'] ?? 0.5;

        if ($this->shouldTriggerFault($probability)) {
            $responseData = $this->getResponseForStub($stub, $request);
            $body = $responseData['body'];
            $corruptedBody = substr($body, 0, (int) (strlen($body) / 2)) . "\x00\xFF\xFE" . random_bytes(10);

            return new Response(
                $responseData['status'],
                $responseData['headers'],
                $corruptedBody
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $stub
     */
    private function applyChainedFaults(array $config, array $stub, ServerRequestInterface $request): Response|Promise|null
    {
        $faults = $config['faults'] ?? [];

        foreach ($faults as $fault) {
            $result = $this->applyFault($fault, $stub, $request);
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    private function shouldTriggerFault(float $probability): bool
    {
        return (random_int(0, 10000) / 10000) < $probability;
    }
}
