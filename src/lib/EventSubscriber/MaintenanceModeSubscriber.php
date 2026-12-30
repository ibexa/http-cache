<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\HttpCache\EventSubscriber;

use Ibexa\Contracts\Core\MaintenanceMode\Event\MaintenanceModeEnabledEvent;
use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Throwable;

/**
 * Purges the whole HTTP cache when maintenance mode is enabled with the purge option.
 *
 * @internal
 */
final class MaintenanceModeSubscriber implements EventSubscriberInterface
{
    private PurgeClientInterface $purgeClient;

    private LoggerInterface $logger;

    public function __construct(
        PurgeClientInterface $purgeClient,
        ?LoggerInterface $logger = null
    ) {
        $this->purgeClient = $purgeClient;
        $this->logger = $logger ?? new NullLogger();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            MaintenanceModeEnabledEvent::class => 'onMaintenanceModeEnabled',
        ];
    }

    public function onMaintenanceModeEnabled(MaintenanceModeEnabledEvent $event): void
    {
        if (!$event->shouldPurge()) {
            return;
        }

        // Maintenance mode is already stored at this point: a failing purge must not turn enabling into an error.
        try {
            $this->purgeClient->purgeAll();
        } catch (Throwable $e) {
            $this->logger->error(
                'Maintenance mode was enabled, but purging the HTTP cache failed; purge it manually: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return;
        }

        $this->logger->info('HTTP cache purged because maintenance mode was enabled.');
    }
}
