<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\LoginProviderAdminController;
use App\Entity\User;
use App\Entity\UserSession;
use App\Enum\AuthMethod;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\GoogleOAuthClient;
use App\Service\Auth\GoogleOAuthSettings;
use App\Service\Auth\HitobitoOAuthClient;
use App\Service\Auth\MiDataBundOrganisationMapping;
use App\Service\Auth\OAuthProviderConfig;
use App\Service\Auth\MiDataOAuthSettings;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class LoginProviderAdminControllerTest extends TestCase
{
    private User $user;
    private CurrentAuthSession $currentSession;
    private MiDataOAuthSettings $settings;
    private GoogleOAuthSettings $googleSettings;
    private MiDataBundOrganisationMapping $bundOrganisation;

    protected function setUp(): void
    {
        $this->user = (new User())->setId('superadmin001');
        $this->currentSession = new CurrentAuthSession();
        $this->settings = $this->createMock(MiDataOAuthSettings::class);
        $this->settings->method('effective')->willReturn(new OAuthProviderConfig(
            MiDataOAuthSettings::SOURCE_DATABASE,
            true,
            'https://pbs.puzzle.ch',
            'test-client',
            'test-secret',
            '',
        ));
        $this->bundOrganisation = $this->createMock(MiDataBundOrganisationMapping::class);
        $this->googleSettings = $this->createMock(GoogleOAuthSettings::class);
        $this->googleSettings->method('provider')->willReturn('google');
        $this->googleSettings->method('usesIssuer')->willReturn(false);
        $this->googleSettings->method('knownIssuers')->willReturn([]);
        $this->googleSettings->method('effective')->willReturn(new OAuthProviderConfig(
            GoogleOAuthSettings::SOURCE_ENV,
            true,
            '',
            'google-client',
            'google-secret',
            '',
        ));
    }

    public function testChangeWithoutFreshStepUpAsksForSecondFactor(): void
    {
        $session = new UserSession($this->user, AuthMethod::PASSWORD);
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::never())->method('save');

        $response = $this->controller()->put('midata', $this->putRequest());

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('step_up_required', json_decode((string) $response->getContent(), true)['error']);
    }

    public function testOlderStepUpIsNotEnoughForAChange(): void
    {
        $session = (new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp();
        (new \ReflectionProperty(UserSession::class, 'stepUpAt'))->setValue($session, new \DateTime('-5 minutes'));
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::never())->method('save');

        $response = $this->controller()->put('midata', $this->putRequest());

        self::assertSame(403, $response->getStatusCode());
    }

    public function testChangeConsumesTheStepUpAndNeverReturnsTheSecret(): void
    {
        $session = (new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp();
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::once())->method('save')
            ->with(true, 'https://pbs.puzzle.ch', 'test-client', 'test-secret', '', $this->user);

        $response = $this->controller()->put('midata', $this->putRequest());

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertNull($session->getStepUpAt());
        self::assertNotNull($session->getMfaVerifiedAt());
        self::assertStringNotContainsString('test-secret', (string) $response->getContent());
        self::assertTrue(json_decode((string) $response->getContent(), true)['client_secret_configured']);

        $second = $this->controller()->put('midata', $this->putRequest());
        self::assertSame(403, $second->getStatusCode());
    }

    public function testDeleteAlsoNeedsAFreshStepUp(): void
    {
        $this->currentSession->setAuthenticated(new UserSession($this->user, AuthMethod::PASSWORD));
        $this->settings->expects(self::never())->method('deleteStored');

        self::assertSame(403, $this->controller()->delete('midata')->getStatusCode());
    }

    public function testGoogleUsesItsOwnSettingsAndNeverReturnsTheSecret(): void
    {
        $session = (new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp();
        $this->currentSession->setAuthenticated($session);
        $this->settings->expects(self::never())->method('save');
        $this->googleSettings->expects(self::once())->method('save')
            ->with(true, '', 'google-client', null, '', $this->user);

        $response = $this->controller()->put('google', new Request(content: (string) json_encode([
            'enabled' => true,
            'client_id' => 'google-client',
            'redirect_uri' => '',
        ])));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode((string) $response->getContent(), true);
        self::assertSame('google', $data['provider']);
        self::assertFalse($data['uses_issuer']);
        self::assertSame('https://app.ematchef.test/api/auth/google/callback', $data['effective_redirect_uri']);
        self::assertStringNotContainsString('google-secret', (string) $response->getContent());
        self::assertNull($session->getStepUpAt());
    }

    public function testGetNeedsNoStepUp(): void
    {
        $response = $this->controller()->get('google');

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue(json_decode((string) $response->getContent(), true)['configured']);
    }

    public function testMiDataSaveAssignsTheBundOrganisation(): void
    {
        $this->currentSession->setAuthenticated((new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp());
        $this->bundOrganisation->expects(self::once())->method('assign')->with('org-pbs');
        $this->settings->expects(self::once())->method('save');

        $response = $this->controller()->put('midata', $this->putRequest(['bund_organisation_id' => 'org-pbs']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testRejectedBundOrganisationSavesNothingAndKeepsTheStepUp(): void
    {
        $session = (new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp();
        $this->currentSession->setAuthenticated($session);
        $this->bundOrganisation->method('assign')->willThrowException(new \InvalidArgumentException('schon Abteilungen'));
        $this->settings->expects(self::never())->method('save');

        $response = $this->controller()->put('midata', $this->putRequest(['bund_organisation_id' => 'org-other']));

        self::assertSame(422, $response->getStatusCode());
        self::assertNotNull($session->getStepUpAt());
    }

    public function testGoogleRejectsABundOrganisation(): void
    {
        $this->currentSession->setAuthenticated((new UserSession($this->user, AuthMethod::PASSWORD))->markStepUp());
        $this->bundOrganisation->expects(self::never())->method('assign');

        self::assertSame(400, $this->controller()->put('google', $this->putRequest(['bund_organisation_id' => 'org-pbs']))->getStatusCode());
    }

    /** @param array<string, mixed> $extra */
    private function putRequest(array $extra = []): Request
    {
        return new Request(content: (string) json_encode($extra + [
            'enabled' => true,
            'issuer' => 'https://pbs.puzzle.ch',
            'client_id' => 'test-client',
            'client_secret' => 'test-secret',
            'redirect_uri' => '',
        ]));
    }

    private function controller(): LoginProviderAdminController
    {
        $controller = new LoginProviderAdminController(
            $this->settings,
            new HitobitoOAuthClient(new MockHttpClient(), 'https://app.ematchef.test', 'https://db.scout.ch', settings: $this->settings),
            $this->googleSettings,
            new GoogleOAuthClient(new MockHttpClient(), 'https://app.ematchef.test', settings: $this->googleSettings),
            $this->currentSession,
            $this->createMock(EntityManagerInterface::class),
            $this->bundOrganisation,
        );
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($this->user, 'api', ['ROLE_USER', 'ROLE_SUPERADMIN']));
        $container = new Container();
        $container->set('security.token_storage', $tokenStorage);
        $controller->setContainer($container);

        return $controller;
    }
}
