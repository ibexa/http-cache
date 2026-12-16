<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\HttpCache\EventSubscriber;

use Ibexa\Contracts\Core\MaintenanceMode\Event\MaintenanceModeEnabledEvent;
use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Ibexa\HttpCache\EventSubscriber\MaintenanceModeSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \Ibexa\HttpCache\EventSubscriber\MaintenanceModeSubscriber
 */
final class MaintenanceModeSubscriberTest extends TestCase
{
    public function testSubscribesToEnabledEventOnly(): void
    {
        self::assertSame(
            [MaintenanceModeEnabledEvent::class => 'onMaintenanceModeEnabled'],
            MaintenanceModeSubscriber::getSubscribedEvents()
        );
    }

    public function testPurgesAllAndLogsWhenPurgeRequested(): void
    {
        $purgeClient = $this->createMock(PurgeClientInterface::class);
        $purgeClient->expects(self::once())->method('purgeAll');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info');

        $subscriber = new MaintenanceModeSubscriber($purgeClient, $logger);
        $subscriber->onMaintenanceModeEnabled(new MaintenanceModeEnabledEvent([], null, null, true));
    }

    public function testDoesNothingWhenPurgeNotRequested(): void
    {
        $purgeClient = $this->createMock(PurgeClientInterface::class);
        $purgeClient->expects(self::never())->method('purgeAll');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('info');

        $subscriber = new MaintenanceModeSubscriber($purgeClient, $logger);
        $subscriber->onMaintenanceModeEnabled(new MaintenanceModeEnabledEvent([], null, null, false));
    }
}
