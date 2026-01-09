<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

trait ServerMockTrait
{
    protected ?MockServer $mockServer = null;

    protected function setUpServerMock(): void
    {
        $this->mockServer = MockServer::start();
    }

    protected function tearDownServerMock(): void
    {
        if ($this->mockServer !== null) {
            $this->mockServer->shutdown();
            $this->mockServer = null;
        }
    }

    protected function getMockServer(): MockServer
    {
        if ($this->mockServer === null) {
            throw new \RuntimeException('Mock server not started. Call setUpServerMock() first.');
        }

        return $this->mockServer;
    }

    protected function getMockServerUri(): string
    {
        return $this->getMockServer()->uri();
    }
}
