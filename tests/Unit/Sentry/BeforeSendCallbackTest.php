<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sentry;

use App\Sentry\BeforeSendCallback;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\ConnectionException;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\Messenger\Exception\TransportException;

final class BeforeSendCallbackTest extends TestCase
{
    private function event(?string $environment): Event
    {
        $event = Event::createEvent();
        $event->setEnvironment($environment);

        return $event;
    }

    private function hint(\Throwable $exception): EventHint
    {
        return EventHint::fromArray(['exception' => $exception]);
    }

    private function connectionException(): ConnectionException
    {
        $driverException = $this->createMock(DriverException::class);

        return new ConnectionException($driverException, null);
    }

    public function testConnectionErrorIsFilteredInNonProd(): void
    {
        $callback = new BeforeSendCallback();

        self::assertNull($callback($this->event('nonprod'), $this->hint($this->connectionException())));
    }

    public function testConnectionErrorIsKeptInProd(): void
    {
        $callback = new BeforeSendCallback();

        foreach (['prod', 'production', null, 'unknown-env'] as $environment) {
            $event = $this->event($environment);
            self::assertSame($event, $callback($event, $this->hint($this->connectionException())));
        }
    }

    public function testOtherExceptionIsKeptInNonProd(): void
    {
        $callback = new BeforeSendCallback();
        $event = $this->event('nonprod');

        self::assertSame($event, $callback($event, $this->hint(new \RuntimeException('Boom'))));
        self::assertSame($event, $callback($event, $this->hint(new \PDOException('SQLSTATE[23505]: Unique violation'))));
        self::assertSame($event, $callback($event, null));
    }

    public function testWrappedConnectionErrorIsFilteredInNonProd(): void
    {
        $callback = new BeforeSendCallback();
        $wrapped = new TransportException('Messenger transport failed', 0, $this->connectionException());
        $pdo = new \RuntimeException('Worker failed', 0, new \PDOException('SQLSTATE[08006] [7] FATAL: terminating connection due to administrator command'));

        self::assertNull($callback($this->event('nonprod'), $this->hint($wrapped)));
        self::assertNull($callback($this->event('nonprod'), $this->hint($pdo)));
    }
}
