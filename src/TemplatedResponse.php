<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

class TemplatedResponse
{
    private int $status = 200;

    /** @var array<string, string> */
    private array $headers = [];

    private string $bodyTemplate = '';

    public static function create(int $status = 200): self
    {
        $response = new self();
        $response->status = $status;

        return $response;
    }

    public static function json(string $template, int $status = 200): self
    {
        return self::create($status)
            ->withHeader('Content-Type', 'application/json')
            ->withBodyTemplate($template);
    }

    public function withStatus(int $status): self
    {
        $clone = clone $this;
        $clone->status = $status;

        return $clone;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;

        return $clone;
    }

    public function withBodyTemplate(string $template): self
    {
        $clone = clone $this;
        $clone->bodyTemplate = $template;

        return $clone;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBodyTemplate(): string
    {
        return $this->bodyTemplate;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(array $context): Response
    {
        $body = $this->renderTemplate($this->bodyTemplate, $context);

        $response = Response::create($this->status)->withBody($body);

        foreach ($this->headers as $name => $value) {
            $response = $response->withHeader($name, $this->renderTemplate($value, $context));
        }

        return $response;
    }

    /**
     * Render a template string with context variables.
     *
     * Supports:
     * - {{request.path}} - Request path
     * - {{request.method}} - Request method
     * - {{request.query.param}} - Query parameter
     * - {{request.header.name}} - Request header
     * - {{request.body}} - Raw request body
     * - {{request.jsonBody.field}} - JSON body field
     * - {{now}} - Current timestamp
     * - {{randomInt}} - Random integer
     * - {{uuid}} - Random UUID
     *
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
        // Built-in variables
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

        // Request variables
        if (str_starts_with($key, 'request.')) {
            return $this->resolveRequestVariable(substr($key, 8), $context);
        }

        // Direct context lookup
        return $this->getNestedValue($context, $key) ?? $matches[0] ?? '';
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

            return (string) ($headers[$header][0] ?? $headers[$header] ?? '');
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
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'headers' => $this->headers,
            'bodyTemplate' => $this->bodyTemplate,
        ];
    }
}
