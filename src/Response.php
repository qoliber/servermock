<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

use React\Http\Message\Response as ReactResponse;

class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private int $status = 200,
        private array $headers = [],
        private string $body = ''
    ) {
    }

    public static function create(int $status = 200): self
    {
        $response = new self();
        $response->status = $status;

        return $response;
    }

    public static function ok(): self
    {
        return self::create(200);
    }

    public static function notFound(): self
    {
        return self::create(404);
    }

    public static function serverError(): self
    {
        return self::create(500);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return self::create($status)
            ->withHeader('Content-Type', 'application/json')
            ->withBody(json_encode($data, JSON_THROW_ON_ERROR));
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

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        $clone = clone $this;
        $clone->headers = array_merge($clone->headers, $headers);

        return $clone;
    }

    public function withBody(string $body): self
    {
        $clone = clone $this;
        $clone->body = $body;

        return $clone;
    }

    public function toReactResponse(): ReactResponse
    {
        return new ReactResponse($this->status, $this->headers, $this->body);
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

    public function getBody(): string
    {
        return $this->body;
    }
}
