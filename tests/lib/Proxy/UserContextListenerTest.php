<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\HttpCache\Proxy;

use FOS\HttpCache\SymfonyCache\CacheInvalidation;
use FOS\HttpCache\SymfonyCache\EventDispatchingHttpCache;
use Ibexa\HttpCache\Proxy\UserContextListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpCache\Esi;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\StoreInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Runs the listener within Symfony's HttpCache, which creates the ESI sub-requests.
 *
 * @covers \Ibexa\HttpCache\Proxy\UserContextListener
 */
final class UserContextListenerTest extends TestCase
{
    private const string USER_HASH_HEADER = 'X-User-Context-Hash';
    private const string CLIENT_ACCEPT = 'text/html,image/webp';

    /** @var array<string, string|null> user context hashes received by the application, indexed by path */
    private array $receivedHashes = [];

    /** @var array<string, string|null> Accept headers received by the application, indexed by path */
    private array $receivedAccepts = [];

    /**
     * @dataProvider provideForMethods
     */
    public function testEsiFragmentsAreRenderedWithUserContextHash(
        string $method,
        ?string $expectedPageHash
    ): void {
        $response = $this->createHttpCache()->handle($this->createPageRequest($method));

        self::assertSame('page with first and second fragment', $response->getContent());
        self::assertSame(
            ['/page' => $expectedPageHash, '/first' => 'user-hash', '/second' => 'user-hash'],
            $this->receivedHashes
        );
        self::assertSame(
            ['/page' => self::CLIENT_ACCEPT, '/first' => self::CLIENT_ACCEPT, '/second' => self::CLIENT_ACCEPT],
            $this->receivedAccepts
        );
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public function provideForMethods(): iterable
    {
        yield 'hash looked up for the page' => [Request::METHOD_GET, 'user-hash'];
        yield 'hash looked up for the first fragment' => [Request::METHOD_POST, null];
    }

    /**
     * @dataProvider provideForForgedHeaders
     */
    public function testUserContextHeadersSentByClientAreRejected(
        string $name,
        string $value
    ): void {
        $request = $this->createPageRequest(Request::METHOD_GET);
        $request->headers->set($name, $value);

        $response = $this->createHttpCache()->handle($request);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame([], $this->receivedHashes);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function provideForForgedHeaders(): iterable
    {
        yield 'hash' => [self::USER_HASH_HEADER, 'forged-hash'];
        yield 'hash lookup' => ['Accept', 'application/vnd.fos.user-context-hash'];
    }

    private function createPageRequest(string $method): Request
    {
        return Request::create('/page', $method, [], ['eZSESSID' => 'session-id'], [], ['HTTP_ACCEPT' => self::CLIENT_ACCEPT]);
    }

    private function createHttpCache(): HttpKernelInterface
    {
        $application = $this->createStub(HttpKernelInterface::class);
        $application->method('handle')->willReturnCallback(
            fn (Request $request): Response => $this->handleApplicationRequest($request)
        );

        $httpCache = new class($application, $this->createStub(StoreInterface::class), new Esi()) extends HttpCache implements CacheInvalidation {
            use EventDispatchingHttpCache;

            public function fetch(
                Request $request,
                $catch = false
            ): Response {
                return parent::fetch($request, $catch);
            }
        };
        $httpCache->addSubscriber(new UserContextListener(['session_name_prefix' => 'eZSESSID']));

        return $httpCache;
    }

    private function handleApplicationRequest(Request $request): Response
    {
        $path = $request->getPathInfo();
        if ($path === '/_fos_user_context_hash') {
            return new Response('', Response::HTTP_OK, [self::USER_HASH_HEADER => 'user-hash']);
        }

        $this->receivedHashes[$path] = $request->headers->get(self::USER_HASH_HEADER);
        $this->receivedAccepts[$path] = $request->headers->get('Accept');

        if ($path !== '/page') {
            return new Response(ltrim($path, '/'));
        }

        return new Response(
            'page with <esi:include src="/first" onerror="continue" /> and <esi:include src="/second" onerror="continue" /> fragment',
            Response::HTTP_OK,
            ['Content-Type' => 'text/html', 'Surrogate-Control' => 'content="ESI/1.0"']
        );
    }
}
