<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\QrResolveController;
use App\Entity\User;
use App\Service\Public\QrResolution;
use App\Service\Public\QrResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class QrResolveControllerTest extends TestCase
{
    private function controller(QrResolver $resolver, int $limit = 3): QrResolveController
    {
        $factory = static fn (string $id, int $limit): RateLimiterFactory => new RateLimiterFactory(['id' => $id, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => '1 minute'], new InMemoryStorage());

        return new QrResolveController($resolver, $factory('qr_resolve', $limit), $factory('qr_resolve_user', 2 * $limit));
    }

    private function request(string $ip): Request
    {
        return Request::create('/api/qr/x', 'GET', server: ['REMOTE_ADDR' => $ip]);
    }

    public function testMapsTheResolutionToStatusAndBody(): void
    {
        $resolver = $this->createMock(QrResolver::class);
        $resolver->method('resolve')->willReturn(new QrResolution(QrResolution::REVOKED, code: 'ABC'));

        $response = $this->controller($resolver)->resolve($this->request('10.0.0.1'), 'abc');

        self::assertSame(410, $response->getStatusCode());
        self::assertSame('revoked', json_decode((string) $response->getContent(), true)['state']);
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testLimitsRequestsPerIpAddress(): void
    {
        $resolver = $this->createMock(QrResolver::class);
        $resolver->expects(self::exactly(4))->method('resolve')->willReturn(new QrResolution(QrResolution::UNKNOWN));
        $controller = $this->controller($resolver);

        $statuses = [];
        for ($i = 0; $i < 4; ++$i) {
            $statuses[] = $controller->resolve($this->request('10.0.0.1'), 'x')->getStatusCode();
        }
        $other = $controller->resolve($this->request('10.0.0.2'), 'x')->getStatusCode();

        self::assertSame([404, 404, 404, 429], $statuses);
        self::assertSame(404, $other, 'eine andere IP hat ein eigenes Kontingent');
    }

    public function testSignedInPeopleHaveTheirOwnLargerLimit(): void
    {
        $resolver = $this->createStub(QrResolver::class);
        $resolver->method('resolve')->willReturn(new QrResolution(QrResolution::UNKNOWN));
        $controller = $this->controller($resolver, 1);
        $user = static fn (string $id): User => (new User())->setId($id);
        $status = fn (?User $user): int => $controller->resolve($this->request('10.0.0.4'), 'x', $user)->getStatusCode();

        self::assertSame([404, 404, 429], [$status($user('ousa')), $status($user('ousa')), $status($user('ousa'))]);
        self::assertSame(404, $status($user('ousb')), 'eine andere Person an derselben IP hat ein eigenes Kontingent');
        self::assertSame([404, 429], [$status(null), $status(null)], 'ohne Anmeldung gilt weiterhin die IP');
    }

    public function testTooManyRequestsCarryRetryAfter(): void
    {
        $resolver = $this->createStub(QrResolver::class);
        $resolver->method('resolve')->willReturn(new QrResolution(QrResolution::UNKNOWN));
        $controller = $this->controller($resolver, 1);
        $controller->resolve($this->request('10.0.0.3'), 'x');

        $response = $controller->resolve($this->request('10.0.0.3'), 'x');

        self::assertSame(429, $response->getStatusCode());
        self::assertNotNull($response->headers->get('Retry-After'));
    }
}
