<?php

namespace App\Service\Mail;

use App\Entity\LogSystemMail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Versand über {@see MailTransportResolver}; optional globales Reply-To; Mail-ID und Versandprotokoll (log_system_mail).
 */
final class AppMailer implements MailerInterface
{
    public function __construct(
        private MailTransportResolver $transportResolver,
        private MailOutboundSettingsStore $mailOutboundSettingsStore,
        private MailSendLogStore $mailSendLog,
    ) {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($message instanceof Email) {
            $reply = $this->mailOutboundSettingsStore->getGlobalReplyToAddress();
            if ($reply !== null && $message->getReplyTo() === []) {
                $message = clone $message;
                $message->replyTo($reply);
            }

            $kind = MailLogKind::read($message);
            $context = MailLogKind::readContext($message);
            $to = MailLogKind::firstAddress($message, 'to');
            $subject = (string) $message->getSubject();
            $mailId = MailLogKind::readMailId($message) ?? $this->mailSendLog->newMailId();

            $message = clone $message;
            $headers = $message->getHeaders();
            foreach ([MailLogKind::HEADER, MailLogKind::MAIL_ID_HEADER, ...array_values(MailLogKind::CONTEXT_HEADERS)] as $internal) {
                $headers->remove($internal);
            }
            $headers->addTextHeader(MailLogKind::MAIL_ID_HEADER, $mailId);
            // Mail-Fuss (_frame.html) zeigt die Mail-ID; der Platzhalter bleibt beim Rendern stehen.
            $html = $message->getHtmlBody();
            if (\is_string($html) && str_contains($html, '{{mail_id}}')) {
                $message->html(str_replace('{{mail_id}}', htmlspecialchars($mailId, ENT_QUOTES, 'UTF-8'), $html));
            }

            try {
                $mailer = new Mailer($this->transportResolver->getTransport());
                $mailer->send($message, $envelope);
                $this->mailSendLog->append($mailId, $kind, $to, $subject, LogSystemMail::STATUS_SENT, null, $context);
            } catch (\Throwable $e) {
                $detail = trim($e->getMessage());
                $this->mailSendLog->append(
                    $mailId,
                    $kind,
                    $to,
                    $subject,
                    LogSystemMail::STATUS_FAILED,
                    $detail !== '' ? $detail : 'Versand fehlgeschlagen',
                    $context
                );
                throw $e;
            }

            return;
        }

        $mailer = new Mailer($this->transportResolver->getTransport());
        $mailer->send($message, $envelope);
    }
}
