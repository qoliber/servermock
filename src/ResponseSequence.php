<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

class ResponseSequence
{
    /** @var Response[] */
    private array $responses = [];

    private bool $repeat = false;

    public static function create(): self
    {
        return new self();
    }

    public function then(Response $response): self
    {
        $this->responses[] = $response;

        return $this;
    }

    public function thenJson(mixed $data, int $status = 200): self
    {
        return $this->then(Response::json($data, $status));
    }

    public function thenOk(string $body = ''): self
    {
        return $this->then(Response::ok()->withBody($body));
    }

    public function thenNotFound(string $body = 'Not Found'): self
    {
        return $this->then(Response::notFound()->withBody($body));
    }

    public function thenServerError(string $body = 'Internal Server Error'): self
    {
        return $this->then(Response::serverError()->withBody($body));
    }

    public function thenStatus(int $status, string $body = ''): self
    {
        return $this->then(Response::create($status)->withBody($body));
    }

    public function repeat(): self
    {
        $this->repeat = true;

        return $this;
    }

    /**
     * @return Response[]
     */
    public function getResponses(): array
    {
        return $this->responses;
    }

    public function shouldRepeat(): bool
    {
        return $this->repeat;
    }

    /**
     * @return array<int, array{status: int, headers: array<string, string>, body: string}>
     */
    public function toArray(): array
    {
        return array_map(
            fn (Response $r) => [
                'status' => $r->getStatus(),
                'headers' => $r->getHeaders(),
                'body' => $r->getBody(),
            ],
            $this->responses
        );
    }
}
