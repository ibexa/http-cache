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
    private const ACCEPT_HEADER = 'Accept';
    private const USER_HASH_ACCEPT = 'application/vnd.fos.user-context-hash';

    /** Accept header of the request the hash was last looked up for. */
    private ?string $originalAccept = null;

    public function preHandle(CacheEvent $event): void
    {
        if ($event->getRequestType() === HttpKernelInterface::SUB_REQUEST) {
            $this->removeCopiedUserContextHeaders($event->getRequest());
        }

        parent::preHandle($event);
    }

    /**
     * Symfony copies the headers of the last main request to ESI sub-requests. They include the hash set by this
     * listener or, when the hash was looked up for a previous sub-request, the Accept header of that lookup.
     * The parent would take both for a forged request and answer with 400.
     */
    private function removeCopiedUserContextHeaders(Request $subRequest): void
    {
        $subRequest->headers->remove(self::USER_HASH_HEADER);

        if ($subRequest->headers->get(self::ACCEPT_HEADER) === self::USER_HASH_ACCEPT) {
            $subRequest->headers->remove(self::ACCEPT_HEADER);
            if ($this->originalAccept !== null) {
                $subRequest->headers->set(self::ACCEPT_HEADER, $this->originalAccept);
            }
        }
    }

    protected function cleanupHashLookupRequest(
        Request $hashLookupRequest,
        Request $originalRequest
    ): void {
        parent::cleanupHashLookupRequest($hashLookupRequest, $originalRequest);
        $this->originalAccept = $originalRequest->headers->get(self::ACCEPT_HEADER);
        // Embed the original request as we need it to match the SiteAccess.
        $hashLookupRequest->attributes->set('_ez_original_request', $originalRequest);
    }
}

class_alias(UserContextListener::class, 'EzSystems\PlatformHttpCacheBundle\Proxy\UserContextListener');
