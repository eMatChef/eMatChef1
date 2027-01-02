<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Entity\LogSystemSecurity;
use App\Entity\Profile;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\Auth\SecurityAlertToken;
use App\Service\Auth\SecurityNotificationService;
use App\Service\Auth\UserSessionManager;
use App\Service\Mail\MailSendLogStore;
use App\Service\VerificationEmailService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class SecurityNotificationServiceTest extends TestCase
{
    public function testPrimaryEmailChangeInformsOldAndNewAddressWithReportLink(): void
    {
        $mails = $this->createMock(VerificationEmailService::class);
        $sent = [];
        $mails->expects(self::exactly(2))->method('sendSecurityNotification')
            ->willReturnCallback(function (User $u, string $to, string $event, array $vars, array $facts, ?string $reportUrl, string $mailId) use (&$sent): void {
                $sent[] = [$to, $event, $vars['email'], $reportUrl !== null && str_contains($reportUrl, '/sicherheit/das-war-ich-nicht?token=' . $mailId . '.'), $facts['device']];
            });

        $this->service($mails, $this->log(0))->notifyForAuditEvent($this->event('profile_primary_email_changed', [
            'email' => ['old' => 'alt@example.org', 'new' => 'neu@example.org'],
        ]));

        self::assertSame([
            ['alt@example.org', 'primary_email_changed', 'neu@example.org', true, 'Android, Chrome'],
            ['neu@example.org', 'primary_email_changed', 'neu@example.org', true, 'Android, Chrome'],
        ], $sent);
    }

    public function testDuplicateWithinFiveMinutesIsSkipped(): void
    {
        $mails = $this->createMock(VerificationEmailService::class);
        $mails->expects(self::never())->method('sendSecurityNotification');

        $this->service($mails, $this->log(1))->notifyForAuditEvent($this->event('passkey_added', ['passkey' => ['old' => null, 'new' => 'Laptop']]));
    }

    public function testNewDeviceMailRespectsOptOut(): void
    {
        $mails = $this->createMock(VerificationEmailService::class);
        $mails->expects(self::never())->method('sendSecurityNotification');

        $this->service($mails, $this->log(0), false)->notifyForAuditEvent($this->event('login_success', ['auth_method' => ['old' => null, 'new' => 'password']]));
    }

    public function testThrottledMailHasCountAndReportLink(): void
    {
        $mails = $this->createMock(VerificationEmailService::class);
        $mails->expects(self::once())->method('sendSecurityNotification')
            ->with(self::isInstanceOf(User::class), 'user@example.org', 'login_throttled', ['count' => '7'], self::anything(), self::stringContains('/sicherheit/das-war-ich-nicht?token=sml0000000000000000m.'), 'sml0000000000000000m');
        $log = $this->createMock(MailSendLogStore::class);
        $log->expects(self::once())->method('countRecentSent')->with('security.login_throttled', 'ous0000000000000000u', 'user@example.org', 60)->willReturn(0);
        $log->method('newMailId')->willReturn('sml0000000000000000m');

        $this->service($mails, $log)->notifyLoginThrottled($this->user(), 7, null);
    }

    public function testSendFailureDoesNotPropagate(): void
    {
        $mails = $this->createMock(VerificationEmailService::class);
        $mails->method('sendSecurityNotification')->willThrowException(new \RuntimeException('SMTP down'));

        $this->service($mails, $this->log(0))->notifyForAuditEvent($this->event('totp_disabled', []));
        $this->addToAssertionCount(1);
    }

    private function service(VerificationEmailService $mails, MailSendLogStore $log, bool $notifyNewDevice = true): SecurityNotificationService
    {
        $user = $this->user()->setNotifyNewDeviceLogin($notifyNewDevice);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($user);

        return new SecurityNotificationService(
            $em,
            $mails,
            $log,
            new SecurityAlertToken('secret'),
            $this->createStub(UserSessionManager::class),
            $this->createStub(AuditLogger::class),
            new NullLogger(),
            'https://app.example.org',
        );
    }

    private function log(int $recent): MailSendLogStore
    {
        $log = $this->createStub(MailSendLogStore::class);
        $log->method('countRecentSent')->willReturn($recent);
        $log->method('newMailId')->willReturn('sml0000000000000000m');

        return $log;
    }

    private function user(): User
    {
        $profile = (new Profile())->setEmail('user@example.org');

        return (new User())->setId('ous0000000000000000u')->setProfile($profile);
    }

    /** @param array<string, mixed> $changes */
    private function event(string $action, array $changes): LogSystemSecurity
    {
        $event = new LogSystemSecurity($action, 'user', 'ous0000000000000000u', [], $changes);
        $event->setTargetUserId('ous0000000000000000u');
        $event->setRequestContext(null, 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36');

        return $event;
    }
}
