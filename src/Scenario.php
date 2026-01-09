<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

/**
 * A pre-configured set of stubs that can be applied to a mock server.
 * Useful for setting up complex test scenarios with multiple endpoints.
 */
class Scenario
{
    /** @var array<Mock|Stub> */
    private array $stubs = [];

    private function __construct(
        private readonly string $name
    ) {
    }

    public static function create(string $name): self
    {
        return new self($name);
    }

    /**
     * Add a stub to this scenario.
     */
    public function stub(Mock|Stub $stub): self
    {
        $this->stubs[] = $stub;

        return $this;
    }

    /**
     * Add multiple stubs to this scenario.
     *
     * @param array<Mock|Stub> $stubs
     */
    public function stubs(array $stubs): self
    {
        foreach ($stubs as $stub) {
            $this->stub($stub);
        }

        return $this;
    }

    /**
     * Add a GET endpoint to this scenario.
     */
    public function get(string $path): Mock
    {
        $mock = Mock::get($path);
        $this->stubs[] = $mock;

        return $mock;
    }

    /**
     * Add a POST endpoint to this scenario.
     */
    public function post(string $path): Mock
    {
        $mock = Mock::post($path);
        $this->stubs[] = $mock;

        return $mock;
    }

    /**
     * Add a PUT endpoint to this scenario.
     */
    public function put(string $path): Mock
    {
        $mock = Mock::put($path);
        $this->stubs[] = $mock;

        return $mock;
    }

    /**
     * Add a DELETE endpoint to this scenario.
     */
    public function delete(string $path): Mock
    {
        $mock = Mock::delete($path);
        $this->stubs[] = $mock;

        return $mock;
    }

    /**
     * Add a PATCH endpoint to this scenario.
     */
    public function patch(string $path): Mock
    {
        $mock = Mock::patch($path);
        $this->stubs[] = $mock;

        return $mock;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<Mock|Stub>
     */
    public function getStubs(): array
    {
        return $this->stubs;
    }

    /**
     * Apply this scenario to a mock server.
     */
    public function applyTo(MockServer $server): void
    {
        $server->configure($this->stubs);
    }
}
