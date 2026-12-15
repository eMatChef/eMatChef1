<?php

declare(strict_types=1);

namespace App\Service\Help;

use App\Entity\HelpTextEdit;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Hilfetexte bearbeiten (Entscheid PO 2026-12-08): Benutzer mit `ROLE_HELPEDITOR` ändern die deutsche Kurzhilfe (de.json) und den
 * ausführlichen Teil und die Doku-Seiten (help/de.json). Die Änderungen gelten sofort als Überlagerung in der App und gehen per GitHub-Workflow ins Repo.
 */
final class HelpTextEditService
{
    public const EDITOR_ROLE = 'ROLE_HELPEDITOR';

    private const APP_KEY = '/^(help\.quick\.topics\.[A-Za-z0-9]+\.(title|summary|p[1-9][0-9]?)|grossanlass\.help\.topics\.[A-Za-z0-9]+\.(title|summary|faq\.[A-Za-z0-9_]{1,40}\.(q|a)))$/';
    /** Abschnitte (Punkte, Fragen) lassen sich hinzufügen und entfernen; leerer Text = entfernt. */
    private const SECTION_KEY = '/\.(p[0-9]+|faq\.[A-Za-z0-9_]+\.(q|a))$/';
    /** Ausführliche Seitenhilfe und Doku-Seiten von docs.ematchef.ch (`pages.<gruppe>.<seite>.*`; leere Felder = Seite entfernt). */
    private const DETAIL_KEY = '/^((department|grossanlass)\.[A-Za-z0-9]+|pages\.(start|guides|project|dev)\.[A-Za-z0-9]{1,40}\.(title|description|body))$/';
    /** Texte der öffentlichen Startseite (`public.landing.*`, Bearbeitung in «Site-Inhalt», Superadmin und Webadmin); Karten lassen sich hinzufügen und entfernen. */
    private const LANDING_KEY = '/^public\.landing\.(kicker|heroTitle|heroSubtitle|primaryCta|secondaryCta|intro\.(title|p1|p2)|(features|audiences)\.(title|items\.[fa][1-9][0-9]?\.(title|text))|cta\.(titleSrOnly|text))$/';
    /** Menü: Gruppenreihenfolge, eingeklappte Gruppen, Seitenreihenfolge je Gruppe (Ids mit Komma getrennt; leer = Standard). */
    private const MENU_KEY = '/^(groups|collapsed|pages\.(start|project|guides|dev|department|grossanlass))$/';
    private const APP_MAX = 1000;
    private const DETAIL_MAX = 50000;

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public static function canEdit(User $user): bool
    {
        $roles = $user->getRoles();

        return \in_array(self::EDITOR_ROLE, $roles, true) || \in_array('ROLE_SUPERADMIN', $roles, true);
    }

    /** Wie «Site-Inhalt» (SitePageAdminController): Superadmin oder Webadmin. */
    public static function canEditSite(User $user): bool
    {
        return array_intersect(['ROLE_SUPERADMIN', 'ROLE_WEBADMIN'], $user->getRoles()) !== [];
    }

    /**
     * @param list<mixed> $changes je `{file, key, value, base}`
     * @return int Anzahl gespeicherter Änderungen
     */
    public function save(User $user, array $changes): int
    {
        $rows = [];
        foreach ($changes as $change) {
            if (!\is_array($change)) {
                throw new \InvalidArgumentException('Ungültige Änderung');
            }
            $file = (string) ($change['file'] ?? '');
            $key = (string) ($change['key'] ?? '');
            $value = trim(str_replace("\r\n", "\n", (string) ($change['value'] ?? '')));
            $base = (string) ($change['base'] ?? '');
            $this->validate($file, $key, $value);
            if ($file === HelpTextEdit::FILE_MENU && !\in_array('ROLE_SUPERADMIN', $user->getRoles(), true)) {
                throw new \RuntimeException('Das Menü von docs.ematchef.ch legt nur der Superadmin fest');
            }
            if (self::isLandingKey($key) ? !self::canEditSite($user) : !self::canEdit($user)) {
                throw new \RuntimeException(self::isLandingKey($key)
                    ? 'Die Startseite bearbeiten nur Superadmin und Webadmin'
                    : 'Hilfe bearbeiten ist für dieses Konto nicht freigeschaltet');
            }
            $latest = $this->latestRow($file, $key);
            if ($latest !== null ? $latest->getValue() === $value : $base === $value) {
                continue;
            }
            $rows[] = new HelpTextEdit($file, $key, ($latest?->getRevision() ?? 0) + 1, $value, $base, $user->getId());
        }
        foreach ($rows as $row) {
            $this->entityManager->persist($row);
        }
        $this->entityManager->flush();

        return \count($rows);
    }

    /**
     * Letzte Fassung je Text mit allen Ständen, auf denen sie aufbaut (`accepted`): App und Export wenden die Fassung nur an,
     * wenn der ausgelieferte Text einer davon ist. Ändert die Entwicklung den Text selbst, gewinnt deren Fassung.
     *
     * @return list<array{file: string, key: string, value: string, accepted: list<string>}>
     */
    public function current(): array
    {
        $groups = [];
        foreach ($this->entityManager->getRepository(HelpTextEdit::class)->findBy([], ['revision' => 'ASC']) as $row) {
            $groups[$row->getFile() . "\0" . $row->getKey()][] = $row;
        }
        $out = [];
        foreach ($groups as $rows) {
            $latest = $rows[\count($rows) - 1];
            $accepted = [];
            foreach ($rows as $row) {
                $accepted[] = $row->getBase();
                if ($row !== $latest) {
                    $accepted[] = $row->getValue();
                }
            }
            $accepted = array_values(array_unique(array_filter($accepted, static fn (string $v): bool => $v !== $latest->getValue())));
            $out[] = ['file' => $latest->getFile(), 'key' => $latest->getKey(), 'value' => $latest->getValue(), 'accepted' => $accepted];
        }

        return $out;
    }

    /** @return list<array{id: string, revision: int, value: string, base: string, author: ?string, created_at: string}> */
    public function history(string $file, string $key): array
    {
        $rows = $this->entityManager->getRepository(HelpTextEdit::class)->findBy(['file' => $file, 'key' => $key], ['revision' => 'DESC']);
        $out = [];
        foreach ($rows as $row) {
            $author = $row->getCreatedByUserId() !== null ? $this->entityManager->getRepository(User::class)->find($row->getCreatedByUserId()) : null;
            $out[] = [
                'id' => $row->getId(),
                'revision' => $row->getRevision(),
                'value' => $row->getValue(),
                'base' => $row->getBase(),
                'author' => $author instanceof User ? $author->getProfile()?->getDisplayName() : null,
                'created_at' => $row->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ];
        }

        return $out;
    }

    public function validate(string $file, string $key, string $value): void
    {
        if ($file === HelpTextEdit::FILE_APP && self::isLandingKey($key)) {
            // Leer = Teil ausgeblendet (Karte entfernt, Kicker weg); gleiche Zeichenregeln wie die Kurzhilfe.
            if (mb_strlen($value) > self::APP_MAX) {
                throw new \InvalidArgumentException(sprintf('Startseite: höchstens %d Zeichen', self::APP_MAX));
            }
            if (preg_match('/[{}@|$<>]/', $value) === 1) {
                throw new \InvalidArgumentException('Die Zeichen { } @ | $ < > sind auf der Startseite nicht erlaubt');
            }

            return;
        }
        if ($file === HelpTextEdit::FILE_APP) {
            if (preg_match(self::APP_KEY, $key) !== 1) {
                throw new \InvalidArgumentException('Dieser Text ist nicht bearbeitbar: ' . $key);
            }
            $removable = preg_match(self::SECTION_KEY, $key) === 1;
            if (($value === '' && !$removable) || mb_strlen($value) > self::APP_MAX) {
                throw new \InvalidArgumentException(sprintf('Kurzhilfe: 1 bis %d Zeichen', self::APP_MAX));
            }
            // Sonderzeichen der App-Übersetzungen (vue-i18n: Platzhalter, Verweise) und HTML sind in der Kurzhilfe nicht erlaubt.
            if (preg_match('/[{}@|$<>]/', $value) === 1) {
                throw new \InvalidArgumentException('Die Zeichen { } @ | $ < > sind in der Kurzhilfe nicht erlaubt');
            }

            return;
        }
        if ($file === HelpTextEdit::FILE_DETAIL) {
            if (preg_match(self::DETAIL_KEY, $key) !== 1) {
                throw new \InvalidArgumentException('Dieser Text ist nicht bearbeitbar: ' . $key);
            }
            if (mb_strlen($value) > self::DETAIL_MAX) {
                throw new \InvalidArgumentException(sprintf('Ausführliche Hilfe: höchstens %d Zeichen', self::DETAIL_MAX));
            }

            return;
        }
        if ($file === HelpTextEdit::FILE_MENU) {
            if (preg_match(self::MENU_KEY, $key) !== 1 || preg_match('/^[A-Za-z0-9,]{0,2000}$/', $value) !== 1) {
                throw new \InvalidArgumentException('Ungültige Menü-Einstellung: ' . $key);
            }

            return;
        }
        throw new \InvalidArgumentException('Unbekannte Textquelle');
    }

    private static function isLandingKey(string $key): bool
    {
        return preg_match(self::LANDING_KEY, $key) === 1;
    }

    private function latestRow(string $file, string $key): ?HelpTextEdit
    {
        return $this->entityManager->getRepository(HelpTextEdit::class)->findOneBy(['file' => $file, 'key' => $key], ['revision' => 'DESC']);
    }
}
