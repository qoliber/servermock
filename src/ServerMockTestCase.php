<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

use PHPUnit\Framework\TestCase;

abstract class ServerMockTestCase extends TestCase
{
    protected ?MockServer $mockServer = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockServer = MockServer::start();
    }

    protected function tearDown(): void
    {
        if ($this->mockServer !== null) {
            $this->mockServer->shutdown();
            $this->mockServer = null;
        }

        parent::tearDown();
    }

    protected function getMockServerUri(): string
    {
        if ($this->mockServer === null) {
            throw new \RuntimeException('Mock server not started');
        }

        return $this->mockServer->uri();
    }

    protected function mock(): MockServerContext
    {
        if ($this->mockServer === null) {
            throw new \RuntimeException('Mock server not started');
        }

        return new MockServerContext($this->mockServer);
    }
}

class MockServerContext
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function get(string $path): Mock
    {
        $mock = Mock::get($path);

        return $mock;
    }

    public function post(string $path): Mock
    {
        return Mock::post($path);
    }

    public function put(string $path): Mock
    {
        return Mock::put($path);
    }

    public function patch(string $path): Mock
    {
        return Mock::patch($path);
    }

    public function delete(string $path): Mock
    {
        return Mock::delete($path);
    }

    public function getServer(): MockServer
    {
        return $this->server;
    }
}
