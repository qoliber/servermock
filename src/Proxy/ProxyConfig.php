<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Proxy;

class ProxyConfig
{
    private bool $enabled = false;

    private ?string $targetUrl = null;

    private bool $recordRequests = false;

    /** @var array<int, array{request: array<string, mixed>, response: array<string, mixed>}> */
    private array $recordings = [];

    public function enable(string $targetUrl): self
    {
        $this->enabled = true;
        $this->targetUrl = rtrim($targetUrl, '/');

        return $this;
    }

    public function disable(): self
    {
        $this->enabled = false;

        return $this;
    }

    public function withRecording(): self
    {
        $this->recordRequests = true;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getTargetUrl(): ?string
    {
        return $this->targetUrl;
    }

    public function shouldRecord(): bool
    {
        return $this->recordRequests;
    }

    /**
     * @param array{request: array<string, mixed>, response: array<string, mixed>} $recording
     */
    public function addRecording(array $recording): void
    {
        $this->recordings[] = $recording;
    }

    /**
     * @return array<int, array{request: array<string, mixed>, response: array<string, mixed>}>
     */
    public function getRecordings(): array
    {
        return $this->recordings;
    }

    public function clearRecordings(): void
    {
        $this->recordings = [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'targetUrl' => $this->targetUrl,
            'recordRequests' => $this->recordRequests,
        ];
    }
}
