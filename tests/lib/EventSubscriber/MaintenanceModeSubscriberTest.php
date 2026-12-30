<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\HttpCache\EventSubscriber;

use Ibexa\Contracts\Core\MaintenanceMode\Event\MaintenanceModeChangedEvent;
use Ibexa\Contracts\Core\MaintenanceMode\MaintenanceWindow;
use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Ibexa\HttpCache\EventSubscriber\MaintenanceModeSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \Ibexa\HttpCache\EventSubscriber\MaintenanceModeSubscriber
 */
final class MaintenanceModeSubscriberTest extends TestCase
{
    public function testSubscribesToChangedEvent(): void
    {
        self::assertSame(
            [MaintenanceModeChangedEvent::class => 'onMaintenanceModeChanged'],
            MaintenanceModeSubscriber::getSubscribedEvents()
        );
    }

    /**
     * @dataProvider provideForPurge
     */
    public function testPurgesAllAndLogsOnlyWhenPurgeRequested(
        bool $purge,
        int $expectedCalls
    ): void {
        $purgeClient = $this->createMock(PurgeClientInterface::class);
        $purgeClient->expects(self::exactly($expectedCalls))->method('purgeAll');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly($expectedCalls))->method('info');

        $subscriber = new MaintenanceModeSubscriber($purgeClient, $logger);
        $subscriber->onMaintenanceModeChanged(self::createEvent($purge));
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public function provideForPurge(): iterable
    {
        yield 'purge requested' => [true, 1];
        yield 'purge not requested' => [false, 0];
    }

    /**
     * Maintenance mode is already stored when the event arrives: a failing purge is logged, not thrown.
     */
    public function testFailedPurgeIsLoggedAsErrorAndNotThrown(): void
    {
        $purgeClient = $this->createStub(PurgeClientInterface::class);
        $purgeClient->method('purgeAll')->willThrowException(new RuntimeException('Varnish is unreachable'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains('Varnish is unreachable'));
        $logger->expects(self::never())->method('info');

        (new MaintenanceModeSubscriber($purgeClient, $logger))
            ->onMaintenanceModeChanged(self::createEvent(true));
    }

    private static function createEvent(bool $purge): MaintenanceModeChangedEvent
    {
        return new MaintenanceModeChangedEvent(null, new MaintenanceWindow(null, null, null), $purge);
    }
}
