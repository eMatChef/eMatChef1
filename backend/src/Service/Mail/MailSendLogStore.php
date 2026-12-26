<?php

namespace App\Service\Mail;

use App\Entity\LogSystemMail;
use App\Util\Id\EntityIdFactory;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Versandprotokoll der System-Mails in log_system_mail (ohne Mailinhalt), Aufbewahrung {@see self::RETENTION_DAYS} Tage.
 * Schreibt über DBAL statt über den EntityManager: ein flush() würde sonst offene Änderungen des Aufrufers mitspeichern.
 */
class MailSendLogStore
{
    public const RETENTION_DAYS = 180;

    public function __construct(
        private Connection $connection,
        private EntityIdFactory $ids,
        private LoggerInterface $logger,
    ) {
    }

    /** Neue Mail-ID, z. B. für einen Link in der Mail, bevor sie versendet wird. */
    public function newMailId(): string
    {
        return $this->ids->create(new LogSystemMail());
    }

    /**
     * @param array<string, ?string> $context target_user_id, department_id, organisation_id
     */
    public function append(string $mailId, string $kind, string $to, string $subject, string $status, ?string $error = null, array $context = []): void
    {
        try {
            $to = trim($to);
            $error = $error !== null ? mb_substr(trim($error), 0, 255) : null;
            $this->connection->insert('log_system_mail', [
                'id' => $mailId,
                'occurred_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
                'kind' => mb_substr($kind, 0, 64),
                'recipient' => mb_substr($to !== '' ? $to : '(unbekannt)', 0, 190),
                'subject' => mb_substr(trim($subject), 0, 200),
                'status' => $status,
                'error' => $error !== '' ? $error : null,
                'target_user_id' => $context['target_user_id'] ?? null,
                'department_id' => $context['department_id'] ?? null,
                'organisation_id' => $context['organisation_id'] ?? null,
            ]);
        } catch (\Throwable $e) {
            // Mailversand nicht blockieren, wenn das Protokoll nicht geschrieben werden kann
            $this->logger->warning('log_system_mail konnte nicht geschrieben werden', ['mail_id' => $mailId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Neueste Einträge; mit $mailId nur der Eintrag mit dieser Mail-ID.
     *
     * @return list<array{id: string, at: string, kind: string, status: string, to: string, subject: string, error: ?string, target_user_id: ?string, department_id: ?string, organisation_id: ?string}>
     */
    public function getRecent(int $limit = 100, ?string $mailId = null): array
    {
        $qb = $this->connection->createQueryBuilder()
            ->select('id', 'occurred_at', 'kind', 'status', 'recipient', 'subject', 'error', 'target_user_id', 'department_id', 'organisation_id')
            ->from('log_system_mail')
            ->orderBy('occurred_at', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->setMaxResults(max(1, min(500, $limit)));
        $mailId = trim((string) $mailId);
        if ($mailId !== '') {
            $qb->where('id = :id')->setParameter('id', strtolower($mailId));
        }

        $utc = new \DateTimeZone('UTC');

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'at' => (new \DateTimeImmutable((string) $row['occurred_at'], $utc))->format(\DateTimeInterface::ATOM),
            'kind' => (string) $row['kind'],
            'status' => (string) $row['status'],
            'to' => (string) $row['recipient'],
            'subject' => (string) $row['subject'],
            'error' => $row['error'] !== null ? (string) $row['error'] : null,
            'target_user_id' => $row['target_user_id'] !== null ? (string) $row['target_user_id'] : null,
            'department_id' => $row['department_id'] !== null ? (string) $row['department_id'] : null,
            'organisation_id' => $row['organisation_id'] !== null ? (string) $row['organisation_id'] : null,
        ], $qb->executeQuery()->fetchAllAssociative());
    }

    /** Erfolgreich versendete Mails dieser Art an diesen User und Empfänger in den letzten $minutes Minuten (Deduplizierung). */
    public function countRecentSent(string $kind, string $targetUserId, string $recipient, int $minutes): int
    {
        $since = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-' . $minutes . ' minutes')->format('Y-m-d H:i:s');

        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM log_system_mail WHERE kind = ? AND target_user_id = ? AND recipient = ? AND status = ? AND occurred_at >= ?',
            [$kind, $targetUserId, mb_substr(trim($recipient), 0, 190), LogSystemMail::STATUS_SENT, $since]
        );
    }

    public function countExpired(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM log_system_mail WHERE occurred_at < ?', [$this->cutoff()]);
    }

    public function purgeExpired(): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM log_system_mail WHERE occurred_at < ?', [$this->cutoff()]);
    }

    private function cutoff(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('-' . self::RETENTION_DAYS . ' days')
            ->format('Y-m-d H:i:s');
    }
}
