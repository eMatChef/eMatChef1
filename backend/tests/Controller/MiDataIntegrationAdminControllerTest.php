<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\MiDataIntegrationAdminController;
use App\Entity\User;
use App\Entity\UserSession;
use App\Enum\AuthMethod;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\HitobitoOAuthClient;
use App\Service\Auth\MiDataOAuthConfig;
use App\Service\Auth\MiDataOAuthSettings;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class MiDataIntegrationAdminControllerTest extends TestCase
{
    private User $user;
    private CurrentAuthSession $currentSession;
    private MiDataOAuthSettings $settings;

    protected function setUp(): void
    {
        $this->user = (new User())->setId('superadmin001');
        $this->currentSession = new CurrentAuthSession();
        $this->settings = $this->createMock(MiDataOAuthSettings::class);
        $this->settings->method('effective')->willReturn(new MiDataOAuthConfig(
            MiDataOAuthSettings::SOURCE_DATABASE,
            true,
            'https://pbs.puzzle.ch',
            'test-client',
            'test-secret',
            '',
        ));
    }

    public function testChangeWithoutFreshStepUpAsksForSecondFactor(): void
    {
        $session = new UserSession($this->user, AuthMethod::PASSWORD);
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::never())->method('save');

        $response = $this->controller()->put($this->putRequest());

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('step_up_required', json_decode((string) $response->getContent(), true)['error']);
    }

    public function testOlderStepUpIsNotEnoughForAChange(): void
    {
        $session = (new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp();
        (new \ReflectionProperty(UserSession::class, 'stepUpAt'))->setValue($session, new \DateTime('-5 minutes'));
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::never())->method('save');

        $response = $this->controller()->put($this->putRequest());

        self::assertSame(403, $response->getStatusCode());
    }

    public function testChangeConsumesTheStepUpAndNeverReturnsTheSecret(): void
    {
        $session = (new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp();
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::once())->method('save')
            ->with(true, 'https://pbs.puzzle.ch', 'test-client', 'test-secret', '', $this->user);

        $response = $this->controller()->put($this->putRequest());

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertNull($session->getStepUpAt());
        self::assertNotNull($session->getMfaVerifiedAt());
        self::assertStringNotContainsString('test-secret', (string) $response->getContent());
        self::assertTrue(json_decode((string) $response->getContent(), true)['client_secret_configured']);

        $second = $this->controller()->put($this->putRequest());
        self::assertSame(403, $second->getStatusCode());
    }

    public function testDeleteAlsoNeedsAFreshStepUp(): void
    {
        $this->currentSession->setAuthenticated(new UserSession($this->user, AuthMethod::PASSWORD));
        $this->settings->expects(self::never())->method('deleteStored');

        self::assertSame(403, $this->controller()->delete()->getStatusCode());
    }

    private function putRequest(): Request
    {
        return new Request(content: (string) json_encode([
            'enabled' => true,
            'issuer' => 'https://pbs.puzzle.ch',
            'client_id' => 'test-client',
            'client_secret' => 'test-secret',
            'redirect_uri' => '',
        ]));
    }

    private function controller(): MiDataIntegrationAdminController
    {
        $controller = new MiDataIntegrationAdminController(
            $this->settings,
            new HitobitoOAuthClient(new MockHttpClient(), 'https://app.ematchef.test', 'https://db.scout.ch', settings: $this->settings),
            $this->currentSession,
            $this->createMock(EntityManagerInterface::class),
        );
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($this->user, 'api', ['ROLE_USER', 'ROLE_SUPERADMIN']));
        $container = new Container();
        $container->set('security.token_storage', $tokenStorage);
        $controller->setContainer($container);

        return $controller;
    }
}
