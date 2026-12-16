<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */

namespace Ibexa\HttpCache\Proxy;

use FOS\HttpCache\SymfonyCache\CacheEvent;
use FOS\HttpCache\SymfonyCache\UserContextListener as BaseUserContextListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Extends UserContextSubscriber from FOSHttpCache to include original request.
 *
 * {@inheritdoc}
 */
class UserContextListener extends BaseUserContextListener
{
    private const USER_HASH_HEADER = 'X-User-Context-Hash';

    public function preHandle(CacheEvent $event): void
    {
        // Symfony copies the headers of the main request to ESI sub-requests, including the hash set by this listener.
        // The parent would take it for a forged one and answer with 400.
        if ($event->getRequestType() === HttpKernelInterface::SUB_REQUEST) {
            $event->getRequest()->headers->remove(self::USER_HASH_HEADER);
        }

        parent::preHandle($event);
    }

    protected function cleanupHashLookupRequest(
        Request $hashLookupRequest,
        Request $originalRequest
    ): void {
        parent::cleanupHashLookupRequest($hashLookupRequest, $originalRequest);
        // Embed the original request as we need it to match the SiteAccess.
        $hashLookupRequest->attributes->set('_ez_original_request', $originalRequest);
    }
}

class_alias(UserContextListener::class, 'EzSystems\PlatformHttpCacheBundle\Proxy\UserContextListener');
