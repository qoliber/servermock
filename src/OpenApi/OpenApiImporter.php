<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\OpenApi;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;

/**
 * Import stubs from OpenAPI/Swagger specifications.
 *
 * Usage:
 *   $importer = new OpenApiImporter($server);
 *   $importer->import('openapi.yaml');
 *   $importer->import('https://api.example.com/openapi.json');
 *
 * Options:
 *   $importer->import('openapi.yaml', [
 *       'generateExamples' => true,  // Generate fake example responses
 *       'statusCodes' => [200, 201], // Only import these status codes
 *       'pathPrefix' => '/v1',       // Only import paths starting with this
 *   ]);
 */
class OpenApiImporter
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    /**
     * Import stubs from an OpenAPI specification file.
     *
     * @param string $pathOrUrl Path to file or URL
     * @param array{generateExamples?: bool, statusCodes?: int[], pathPrefix?: string, basePath?: string} $options
     */
    public function import(string $pathOrUrl, array $options = []): void
    {
        $spec = $this->loadSpec($pathOrUrl);
        $mocks = $this->parseSpec($spec, $options);

        if (!empty($mocks)) {
            $this->server->configure($mocks);
        }
    }

    /**
     * Parse spec and return Mocks without mounting.
     *
     * @param string $pathOrUrl Path to file or URL
     * @param array{generateExamples?: bool, statusCodes?: int[], pathPrefix?: string, basePath?: string} $options
     * @return Mock[]
     */
    public function parse(string $pathOrUrl, array $options = []): array
    {
        $spec = $this->loadSpec($pathOrUrl);

        return $this->parseSpec($spec, $options);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadSpec(string $pathOrUrl): array
    {
        if (str_starts_with($pathOrUrl, 'http://') || str_starts_with($pathOrUrl, 'https://')) {
            $content = file_get_contents($pathOrUrl);
        } else {
            if (!file_exists($pathOrUrl)) {
                throw new \RuntimeException("OpenAPI spec file not found: {$pathOrUrl}");
            }
            $content = file_get_contents($pathOrUrl);
        }

        if ($content === false) {
            throw new \RuntimeException("Failed to read OpenAPI spec: {$pathOrUrl}");
        }

        $extension = strtolower(pathinfo($pathOrUrl, PATHINFO_EXTENSION));

        if ($extension === 'yaml' || $extension === 'yml') {
            if (!class_exists(\Symfony\Component\Yaml\Yaml::class)) {
                throw new \RuntimeException(
                    'YAML OpenAPI specs require symfony/yaml. Install with: composer require symfony/yaml'
                );
            }

            return \Symfony\Component\Yaml\Yaml::parse($content);
        }

        $data = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON in OpenAPI spec: ' . json_last_error_msg());
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $spec
     * @param array{generateExamples?: bool, statusCodes?: int[], pathPrefix?: string, basePath?: string} $options
     * @return Mock[]
     */
    private function parseSpec(array $spec, array $options): array
    {
        $mocks = [];
        $basePath = $options['basePath'] ?? $this->getBasePath($spec);
        $generateExamples = $options['generateExamples'] ?? true;
        $statusCodes = $options['statusCodes'] ?? null;
        $pathPrefix = $options['pathPrefix'] ?? null;

        $paths = $spec['paths'] ?? [];

        foreach ($paths as $path => $pathItem) {
            if ($pathPrefix !== null && !str_starts_with($path, $pathPrefix)) {
                continue;
            }

            $fullPath = $basePath . $path;
            $fullPath = $this->convertPathParams($fullPath);

            foreach (['get', 'post', 'put', 'patch', 'delete', 'head', 'options'] as $method) {
                if (!isset($pathItem[$method])) {
                    continue;
                }

                $operation = $pathItem[$method];
                $responses = $operation['responses'] ?? [];

                foreach ($responses as $statusCode => $response) {
                    $statusCode = (int) $statusCode;

                    if ($statusCodes !== null && !in_array($statusCode, $statusCodes, true)) {
                        continue;
                    }

                    $mock = $this->createMock($method, $fullPath, $statusCode, $response, $spec, $generateExamples);

                    if ($mock !== null) {
                        $mocks[] = $mock;
                    }
                }
            }
        }

        return $mocks;
    }

    /**
     * @param array<string, mixed> $spec
     */
    private function getBasePath(array $spec): string
    {
        if (isset($spec['servers'][0]['url'])) {
            $url = $spec['servers'][0]['url'];
            $parsed = parse_url($url);

            return $parsed['path'] ?? '';
        }

        return $spec['basePath'] ?? '';
    }

    /**
     * Convert OpenAPI path params {id} to regex pattern.
     */
    private function convertPathParams(string $path): string
    {
        return preg_replace('/\{[^}]+\}/', '[^/]+', $path);
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, mixed> $spec
     */
    private function createMock(
        string $method,
        string $path,
        int $statusCode,
        array $response,
        array $spec,
        bool $generateExamples
    ): ?Mock {
        $mock = Mock::given(new \Qoliber\ServerMock\Matcher\MethodMatcher(strtoupper($method)))
            ->and(\Qoliber\ServerMock\Matcher\PathMatcher::pattern('#^' . $path . '$#'));

        $body = $this->extractResponseBody($response, $spec, $generateExamples);
        $contentType = $this->extractContentType($response);

        $headers = ['Content-Type' => $contentType];

        $mock->respondWith(new \Qoliber\ServerMock\Response($statusCode, $headers, $body));

        return $mock;
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, mixed> $spec
     */
    private function extractResponseBody(array $response, array $spec, bool $generateExamples): string
    {
        $content = $response['content'] ?? [];

        foreach (['application/json', 'text/json', '*/*'] as $mediaType) {
            if (isset($content[$mediaType])) {
                $mediaContent = $content[$mediaType];

                if (isset($mediaContent['example'])) {
                    return json_encode($mediaContent['example']);
                }

                if (isset($mediaContent['examples'])) {
                    $first = reset($mediaContent['examples']);
                    if (isset($first['value'])) {
                        return json_encode($first['value']);
                    }
                }

                if ($generateExamples && isset($mediaContent['schema'])) {
                    $example = $this->generateExample($mediaContent['schema'], $spec);

                    return json_encode($example);
                }
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $response
     */
    private function extractContentType(array $response): string
    {
        $content = $response['content'] ?? [];

        if (isset($content['application/json'])) {
            return 'application/json';
        }

        $firstKey = array_key_first($content);

        return $firstKey ?? 'application/json';
    }

    /**
     * Generate example data from a JSON schema.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $spec
     * @return mixed
     */
    private function generateExample(array $schema, array $spec): mixed
    {
        if (isset($schema['$ref'])) {
            $schema = $this->resolveRef($schema['$ref'], $spec);
        }

        if (isset($schema['example'])) {
            return $schema['example'];
        }

        $type = $schema['type'] ?? 'object';

        return match ($type) {
            'string' => $this->generateStringExample($schema),
            'integer' => $schema['minimum'] ?? 1,
            'number' => $schema['minimum'] ?? 1.0,
            'boolean' => true,
            'array' => $this->generateArrayExample($schema, $spec),
            'object' => $this->generateObjectExample($schema, $spec),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function generateStringExample(array $schema): string
    {
        if (isset($schema['enum'][0])) {
            return $schema['enum'][0];
        }

        if (isset($schema['format'])) {
            return match ($schema['format']) {
                'date' => '2024-01-15',
                'date-time' => '2024-01-15T10:30:00Z',
                'email' => 'user@example.com',
                'uri', 'url' => 'https://example.com',
                'uuid' => '550e8400-e29b-41d4-a716-446655440000',
                'hostname' => 'example.com',
                'ipv4' => '192.168.1.1',
                'ipv6' => '::1',
                default => 'string',
            };
        }

        return 'string';
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $spec
     * @return array<int, mixed>
     */
    private function generateArrayExample(array $schema, array $spec): array
    {
        if (isset($schema['items'])) {
            return [$this->generateExample($schema['items'], $spec)];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $spec
     * @return array<string, mixed>
     */
    private function generateObjectExample(array $schema, array $spec): array
    {
        $result = [];
        $properties = $schema['properties'] ?? [];

        foreach ($properties as $name => $propSchema) {
            $result[$name] = $this->generateExample($propSchema, $spec);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $spec
     * @return array<string, mixed>
     */
    private function resolveRef(string $ref, array $spec): array
    {
        if (!str_starts_with($ref, '#/')) {
            return [];
        }

        $path = explode('/', substr($ref, 2));
        $current = $spec;

        foreach ($path as $segment) {
            if (!isset($current[$segment])) {
                return [];
            }
            $current = $current[$segment];
        }

        return is_array($current) ? $current : [];
    }
}
