<?php

declare(strict_types=1);

namespace App\Tests\Service\Mail;

use App\Entity\LogSystemMail;
use App\Service\Mail\AppMailer;
use App\Service\Mail\MailLogKind;
use App\Service\Mail\MailOutboundSettingsStore;
use App\Service\Mail\MailSendLogStore;
use App\Service\Mail\MailTransportResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;

class AppMailerLogTest extends TestCase
{
    public function testLogsSentMailWithIdKindAndContext(): void
    {
        $log = $this->createMock(MailSendLogStore::class);
        $log->expects(self::never())->method('newMailId');
        $log->expects(self::once())->method('append')->with(
            'sml0000000000000000x',
            'auth.verify_email',
            'a@example.org',
            'Betreff',
            LogSystemMail::STATUS_SENT,
            null,
            ['target_user_id' => 'ous1', 'department_id' => null, 'organisation_id' => 'org1'],
        );

        $email = (new Email())->from('noreply@example.org')->to('a@example.org')->subject('Betreff')->text('x')->html('<p>Mail-ID: {{mail_id}}</p>');
        $email->getHeaders()->addTextHeader(MailLogKind::MAIL_ID_HEADER, 'sml0000000000000000x');
        MailLogKind::context(MailLogKind::stamp($email, 'auth.verify_email'), 'ous1', '', 'org1');

        $this->mailer($log)->send($email);

        // Das Original bleibt unverändert; Platzhalter und interne Header ersetzt bzw. entfernt nur die versendete Kopie.
        self::assertStringContainsString('{{mail_id}}', (string) $email->getHtmlBody());
    }

    public function testGeneratesMailIdAndLogsFailure(): void
    {
        $settings = $this->createStub(MailOutboundSettingsStore::class);
        $settings->method('resolveMailTransport')->willReturn(['dsn' => 'smtp://127.0.0.1:1', 'cache_key' => 'fail']);
        $log = $this->createMock(MailSendLogStore::class);
        $log->expects(self::once())->method('newMailId')->willReturn('sml1111111111111111y');
        $log->expects(self::once())->method('append')->with(
            'sml1111111111111111y',
            MailLogKind::DEFAULT,
            'b@example.org',
            'S',
            LogSystemMail::STATUS_FAILED,
            self::isString(),
            ['target_user_id' => null, 'department_id' => null, 'organisation_id' => null],
        );

        $this->expectException(\Throwable::class);
        (new AppMailer(new MailTransportResolver($settings, ''), $settings, $log))
            ->send((new Email())->from('noreply@example.org')->to('b@example.org')->subject('S')->text('x'));
    }

    private function mailer(MailSendLogStore $log): AppMailer
    {
        $settings = $this->createStub(MailOutboundSettingsStore::class);
        $settings->method('resolveMailTransport')->willReturn(['dsn' => 'null://null', 'cache_key' => 'null']);

        return new AppMailer(new MailTransportResolver($settings, ''), $settings, $log);
    }
}
