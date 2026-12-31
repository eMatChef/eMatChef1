<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Service\Auth\AdminMfaPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class AdminMfaPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string|null}>
     */
    public static function routes(): iterable
    {
        // Alles Übrige ist für globale Admins gesperrt, bis TOTP eingerichtet ist (kein Code für normale Seiten).
        yield 'normal department function' => ['GET', '/api/departments/abc/activities', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'profile edit' => ['PATCH', '/api/profiles/abc', '{"nickname":"x"}', AdminMfaPolicy::LEVEL_SETUP];
        yield 'own profile read for app start' => ['GET', '/api/profiles/abc', '', null];
        yield 'own user read for app start' => ['GET', '/api/users/abc', '', null];
        yield 'session probe' => ['GET', '/api/auth/session', '', null];
        yield 'logout' => ['POST', '/api/auth/logout', '', null];
        yield 'TOTP status' => ['GET', '/api/profiles/abc/security/totp', '', null];
        yield 'TOTP confirm' => ['POST', '/api/profiles/abc/security/totp/enroll/confirm', '{"code":"1"}', null];
        yield 'public endpoint' => ['GET', '/api/public/departments', '', null];
        yield 'non-api route' => ['GET', '/health', '', null];
        yield 'TOTP setup stays reachable' => ['POST', '/api/profiles/abc/security/totp/enroll', '', null];
        yield 'step-up endpoint stays reachable' => ['POST', '/api/auth/step-up', '{"code":"1"}', null];
        yield 'organisation list' => ['GET', '/api/organisations', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'admin request creation' => ['POST', '/api/join-requests/admin-request', '{}', AdminMfaPolicy::LEVEL_SETUP];
        yield 'admin area' => ['GET', '/api/admin/security-monitoring', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'label service orders' => ['POST', '/api/label-service/orders/plo1/ship', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'label service overview' => ['GET', '/api/label-service', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'label service menu count' => ['GET', '/api/label-service/count', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'admin user list' => ['GET', '/api/users/admin/list', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'admin user detail' => ['GET', '/api/users/u1/admin-detail', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'organisation edit' => ['PATCH', '/api/organisations/o1', '{}', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'mail log' => ['GET', '/api/mail/send-log', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'admin request decision' => ['PATCH', '/api/join-requests/admin-request/r1', '{}', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'admin user: harmless edit is admin level only' => ['PATCH', '/api/users/u1/admin', '{"nickname":"x"}', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'admin user: role change needs step-up' => ['PATCH', '/api/users/u1/admin', '{"global_admin_role":"sub"}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'admin user: scope change needs step-up' => ['PATCH', '/api/users/u1/admin', '{"admin_capabilities":{}}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'admin user: label service grant needs step-up' => ['PATCH', '/api/users/u1/admin', '{"label_service":"all"}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'admin user: email change needs step-up' => ['PATCH', '/api/users/u1/admin', '{"email":"a@b.test"}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'admin user: state change needs step-up' => ['PATCH', '/api/users/u1/admin', '{"state":"inactive"}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'mail settings change needs step-up' => ['PATCH', '/api/mail/settings', '{}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'integration change needs step-up' => ['PUT', '/api/admin/integrations/fcal', '{}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'integration read is admin level' => ['GET', '/api/admin/integrations/fcal', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'midata config change needs step-up' => ['PUT', '/api/admin/integrations/midata', '{}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'midata config delete needs step-up' => ['DELETE', '/api/admin/integrations/midata', '', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'google config change needs step-up' => ['PUT', '/api/admin/integrations/google', '{}', AdminMfaPolicy::LEVEL_STEP_UP];
        yield 'midata connection test is admin level' => ['GET', '/api/admin/integrations/midata/test', '', AdminMfaPolicy::LEVEL_ADMIN];
        yield 'revoke other sessions needs self step-up' => ['POST', '/api/profiles/p1/security/sessions/revoke-others', '', AdminMfaPolicy::LEVEL_SELF_STEP_UP];
        yield 'listing sessions' => ['GET', '/api/profiles/p1/security/sessions', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'revoking one session needs self step-up' => ['DELETE', '/api/profiles/p1/security/sessions/abc', '', AdminMfaPolicy::LEVEL_SELF_STEP_UP];
        yield 'starting to add a passkey needs self step-up' => ['POST', '/api/profiles/p1/security/passkeys/options', '', AdminMfaPolicy::LEVEL_SELF_STEP_UP];
        yield 'removing a passkey needs self step-up' => ['DELETE', '/api/profiles/p1/security/passkeys/spk1', '', AdminMfaPolicy::LEVEL_SELF_STEP_UP];
        yield 'renaming a passkey' => ['PATCH', '/api/profiles/p1/security/passkeys/spk1', '{}', AdminMfaPolicy::LEVEL_SETUP];
        yield 'passkey login options are public' => ['POST', '/api/auth/mfa/passkey-options', '', null];
        yield 'revoking trust' => ['DELETE', '/api/profiles/p1/security/trusted-devices/d1', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'start linking Google needs sensitive-self level' => ['POST', '/api/auth/link/google', '', AdminMfaPolicy::LEVEL_SELF_SENSITIVE];
        yield 'start linking MiData needs sensitive-self level' => ['POST', '/api/auth/link/midata', '', AdminMfaPolicy::LEVEL_SELF_SENSITIVE];
        yield 'unlinking an identity needs sensitive-self level' => ['DELETE', '/api/profiles/p1/security/external-identities/idn1', '', AdminMfaPolicy::LEVEL_SELF_SENSITIVE];
        yield 'approving a warehouse device needs sensitive-self level' => ['POST', '/api/warehouse-devices/pairing/tok/approve', '', AdminMfaPolicy::LEVEL_SELF_SENSITIVE];
        yield 'setting the devices PIN needs sensitive-self level' => ['PUT', '/api/warehouse-devices/departments/d1/pwd1/pin', '', AdminMfaPolicy::LEVEL_SELF_SENSITIVE];
        yield 'listing warehouse devices only needs the admin setup level' => ['GET', '/api/warehouse-devices/departments/d1', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'listing identities' => ['GET', '/api/profiles/p1/security/external-identities', '', AdminMfaPolicy::LEVEL_SETUP];
        yield 'google callback is not step-up gated' => ['GET', '/api/auth/google/callback', '', null];
        yield 'reserved admin 2FA reset path' => ['POST', '/api/admin/security/users/u1/totp-reset', '', AdminMfaPolicy::LEVEL_STEP_UP];
    }

    #[DataProvider('routes')]
    public function testLevels(string $method, string $path, string $body, ?string $expected): void
    {
        $request = Request::create($path, $method, [], [], [], [], $body === '' ? null : $body);

        self::assertSame($expected, (new AdminMfaPolicy())->levelFor($request));
    }
}
