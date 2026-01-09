<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Fault;

/**
 * Fault injection for testing error handling.
 *
 * Usage:
 *   Mock::get('/api/unstable')
 *       ->withFault(Fault::randomServerError(0.3))  // 30% chance of 500
 *       ->respondJson(['data' => 'ok']);
 *
 *   Mock::get('/api/slow')
 *       ->withFault(Fault::randomDelay(100, 2000))  // Random delay 100-2000ms
 *       ->respondJson(['data' => 'ok']);
 *
 *   Mock::get('/api/flaky')
 *       ->withFault(Fault::connectionReset(0.1))  // 10% connection reset
 *       ->respondJson(['data' => 'ok']);
 */
class Fault
{
    private function __construct(
        private readonly string $type,
        private readonly array $config
    ) {
    }

    /**
     * Randomly return a 500 error with given probability.
     *
     * @param float $probability 0.0 to 1.0 (0.3 = 30% chance)
     * @param string $message Error message to return
     */
    public static function randomServerError(float $probability = 0.5, string $message = 'Internal Server Error'): self
    {
        return new self('random_server_error', [
            'probability' => $probability,
            'message' => $message,
        ]);
    }

    /**
     * Randomly return any HTTP error status.
     *
     * @param float $probability 0.0 to 1.0
     * @param int $status HTTP status code (4xx or 5xx)
     */
    public static function randomError(float $probability, int $status, string $message = ''): self
    {
        return new self('random_error', [
            'probability' => $probability,
            'status' => $status,
            'message' => $message,
        ]);
    }

    /**
     * Add random delay to responses.
     *
     * @param int $minMs Minimum delay in milliseconds
     * @param int $maxMs Maximum delay in milliseconds
     */
    public static function randomDelay(int $minMs, int $maxMs): self
    {
        return new self('random_delay', [
            'minMs' => $minMs,
            'maxMs' => $maxMs,
        ]);
    }

    /**
     * Fixed delay for all requests.
     *
     * @param int $ms Delay in milliseconds
     */
    public static function fixedDelay(int $ms): self
    {
        return new self('fixed_delay', [
            'ms' => $ms,
        ]);
    }

    /**
     * Simulate connection reset/drop.
     *
     * @param float $probability 0.0 to 1.0
     */
    public static function connectionReset(float $probability = 0.5): self
    {
        return new self('connection_reset', [
            'probability' => $probability,
        ]);
    }

    /**
     * Simulate empty response (no body).
     *
     * @param float $probability 0.0 to 1.0
     */
    public static function emptyResponse(float $probability = 0.5): self
    {
        return new self('empty_response', [
            'probability' => $probability,
        ]);
    }

    /**
     * Return malformed JSON.
     *
     * @param float $probability 0.0 to 1.0
     */
    public static function malformedJson(float $probability = 0.5): self
    {
        return new self('malformed_json', [
            'probability' => $probability,
        ]);
    }

    /**
     * Simulate timeout (very long delay that typically exceeds client timeout).
     *
     * @param float $probability 0.0 to 1.0
     * @param int $delayMs Delay in ms (default 30s)
     */
    public static function timeout(float $probability = 0.5, int $delayMs = 30000): self
    {
        return new self('timeout', [
            'probability' => $probability,
            'delayMs' => $delayMs,
        ]);
    }

    /**
     * Randomly corrupt response body.
     *
     * @param float $probability 0.0 to 1.0
     */
    public static function corruptBody(float $probability = 0.5): self
    {
        return new self('corrupt_body', [
            'probability' => $probability,
        ]);
    }

    /**
     * Chain multiple faults - all are applied.
     *
     * @param Fault ...$faults
     */
    public static function chain(Fault ...$faults): self
    {
        return new self('chain', [
            'faults' => array_map(fn (Fault $f) => $f->toArray(), $faults),
        ]);
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'config' => $this->config,
        ];
    }
}
