<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\User;
use App\Service\Help\HelpTextEditService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Hilfe bearbeiten (Entscheid PO 2026-12-08): nur mit Recht, nur erlaubte Schlüssel und Zeichen, Verlauf und die Stände (`accepted`),
 * auf denen die letzte Fassung aufbaut. Läuft nur mit EMATCHEF_TEST_DB_URL; jeder Test endet mit Rollback.
 */
final class HelpTextEditIntegrationTest extends TestCase
{
    private const KEY = 'help.quick.topics.materials.summary';

    /** @param callable(HelpTextEditService, User): void $test */
    private function with(callable $test): void
    {
        $url = GrossanlassStaffingIntegrationTest::url();
        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                GrossanlassStaffingIntegrationTest::seed($conn);
                $em->clear();
                $test($c->get(HelpTextEditService::class), $em->find(User::class, 'ushsa000000u'));
            } finally {
                $conn->rollBack();
            }
        }, $url, [HelpTextEditService::class]);
    }

    public function testOnlyEditorsMaySave(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $this->expectException(\RuntimeException::class);
            $svc->save($user, [['file' => 'app', 'key' => self::KEY, 'value' => 'Neu', 'base' => 'Alt']]);
        });
    }

    public function testRejectsForeignKeysAndSpecialCharacters(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $user->getProfile()->setRoles(['ROLE_USER', HelpTextEditService::EDITOR_ROLE]);
            foreach ([
                ['file' => 'app', 'key' => 'auth.login.title', 'value' => 'x'],
                ['file' => 'app', 'key' => self::KEY, 'value' => 'Hallo {name}'],
                ['file' => 'app', 'key' => self::KEY, 'value' => '<b>fett</b>'],
                ['file' => 'app', 'key' => self::KEY, 'value' => ''],
                ['file' => 'detail', 'key' => 'admin.users', 'value' => 'x'],
                ['file' => 'detail', 'key' => 'pages.other.index.body', 'value' => 'x'],
                ['file' => 'detail', 'key' => 'pages.start.index.footer', 'value' => 'x'],
                ['file' => 'other', 'key' => self::KEY, 'value' => 'x'],
            ] as $change) {
                try {
                    $svc->save($user, [$change + ['base' => '']]);
                    self::fail('angenommen: ' . json_encode($change));
                } catch (\InvalidArgumentException) {
                }
            }
            self::assertSame([], $svc->current());
        });
    }

    public function testSectionsCanBeAddedAndRemoved(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $user->getProfile()->setRoles(['ROLE_USER', HelpTextEditService::EDITOR_ROLE]);
            $svc->save($user, [
                ['file' => 'app', 'key' => 'help.quick.topics.dashboard.p4', 'value' => 'Neu', 'base' => ''],
                ['file' => 'app', 'key' => 'help.quick.topics.dashboard.p2', 'value' => '', 'base' => 'Alt'],
                ['file' => 'app', 'key' => 'grossanlass.help.topics.overview.faq.fneu.q', 'value' => 'Frage?', 'base' => ''],
            ]);
            $values = array_column($svc->current(), 'value', 'key');
            self::assertSame('Neu', $values['help.quick.topics.dashboard.p4']);
            self::assertSame('', $values['help.quick.topics.dashboard.p2']);
            self::assertSame('Frage?', $values['grossanlass.help.topics.overview.faq.fneu.q']);
        });
    }

    public function testDocsPagesCanBeAddedAndRemoved(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $user->getProfile()->setRoles(['ROLE_USER', HelpTextEditService::EDITOR_ROLE]);
            self::assertSame(3, $svc->save($user, [
                ['file' => 'detail', 'key' => 'pages.guides.neueSeite.title', 'value' => 'Neue Seite', 'base' => ''],
                ['file' => 'detail', 'key' => 'pages.guides.neueSeite.body', 'value' => str_repeat('Text ', 6000), 'base' => ''],
                ['file' => 'detail', 'key' => 'pages.dev.demoSeed.title', 'value' => '', 'base' => 'Demo-Seed'],
            ]));
            $values = array_column($svc->current(), 'value', 'key');
            self::assertSame('Neue Seite', $values['pages.guides.neueSeite.title']);
            self::assertSame('', $values['pages.dev.demoSeed.title']);
        });
    }

    public function testLandingTextsOnlyForSiteEditors(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $change = ['file' => 'app', 'key' => 'public.landing.audiences.items.a4.title', 'value' => 'Schulen', 'base' => ''];
            $user->getProfile()->setRoles(['ROLE_USER', HelpTextEditService::EDITOR_ROLE]);
            try {
                $svc->save($user, [$change]);
                self::fail('Hilfe-Editor darf die Startseite nicht bearbeiten');
            } catch (\InvalidArgumentException) {
                self::fail('falscher Fehler');
            } catch (\RuntimeException) {
            }
            $user->getProfile()->setRoles(['ROLE_USER', 'ROLE_WEBADMIN']);
            self::assertSame(2, $svc->save($user, [
                $change,
                ['file' => 'app', 'key' => 'public.landing.features.items.f5.text', 'value' => '', 'base' => 'Alt'],
            ]));
            foreach (['public.landing.footer', 'public.landing.features.items.x1.title'] as $key) {
                try {
                    $svc->save($user, [['file' => 'app', 'key' => $key, 'value' => 'x', 'base' => '']]);
                    self::fail('angenommen: ' . $key);
                } catch (\InvalidArgumentException) {
                }
            }
        });
    }

    public function testMenuOnlyForSuperadmin(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $user->getProfile()->setRoles(['ROLE_USER', HelpTextEditService::EDITOR_ROLE]);
            try {
                $svc->save($user, [['file' => 'menu', 'key' => 'groups', 'value' => 'start,guides', 'base' => '']]);
                self::fail('Menü ohne Superadmin gespeichert');
            } catch (\RuntimeException) {
            }
            $user->getProfile()->setRoles(['ROLE_USER', 'ROLE_SUPERADMIN']);
            foreach ([['groups', 'a b'], ['other', 'x'], ['pages.foo', 'x']] as [$key, $value]) {
                try {
                    $svc->save($user, [['file' => 'menu', 'key' => $key, 'value' => $value, 'base' => '']]);
                    self::fail('angenommen: ' . $key);
                } catch (\InvalidArgumentException) {
                }
            }
            self::assertSame(1, $svc->save($user, [['file' => 'menu', 'key' => 'pages.guides', 'value' => 'externeAusleihe,aktivitaetAnlegen', 'base' => '']]));
        });
    }

    public function testHistoryAndAcceptedStates(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $user->getProfile()->setRoles(['ROLE_USER', HelpTextEditService::EDITOR_ROLE]);
            self::assertSame(1, $svc->save($user, [['file' => 'app', 'key' => self::KEY, 'value' => 'Erste', 'base' => 'Alt']]));
            // gleiche Fassung nochmals: keine neue Zeile
            self::assertSame(0, $svc->save($user, [['file' => 'app', 'key' => self::KEY, 'value' => 'Erste', 'base' => 'Alt']]));
            self::assertSame(1, $svc->save($user, [['file' => 'app', 'key' => self::KEY, 'value' => 'Zweite', 'base' => 'Alt']]));
            self::assertSame(1, $svc->save($user, [['file' => 'detail', 'key' => 'grossanlass.shop', 'value' => "## Ablauf\r\n\r\nText", 'base' => '']]));

            $current = $svc->current();
            $app = array_values(array_filter($current, static fn (array $e): bool => $e['key'] === self::KEY))[0];
            self::assertSame('Zweite', $app['value']);
            self::assertEqualsCanonicalizing(['Alt', 'Erste'], $app['accepted']);
            $detail = array_values(array_filter($current, static fn (array $e): bool => $e['file'] === 'detail'))[0];
            self::assertSame("## Ablauf\n\nText", $detail['value']);

            $history = $svc->history('app', self::KEY);
            self::assertSame([2, 1], array_column($history, 'revision'));
            self::assertSame('Zweite', $history[0]['value']);
        });
    }

    public function testSuperadminMayEditWithoutTheFlag(): void
    {
        $this->with(function (HelpTextEditService $svc, User $user): void {
            $user->getProfile()->setRoles(['ROLE_USER', 'ROLE_SUPERADMIN']);
            self::assertTrue(HelpTextEditService::canEdit($user));
        });
    }
}
