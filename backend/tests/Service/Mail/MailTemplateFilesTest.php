<?php

declare(strict_types=1);

namespace App\Tests\Service\Mail;

use App\Service\Mail\MailTemplateContentStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Übersetzte Mailtexte (Weblate): nur bekannte Schlüssel und dieselben Platzhalter wie im Deutschen.
 */
final class MailTemplateFilesTest extends TestCase
{
    private ?string $tmp = null;

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            array_map('unlink', glob($this->tmp.'/config/mail_templates/*') ?: []);
            rmdir($this->tmp.'/config/mail_templates');
            rmdir($this->tmp.'/config');
            rmdir($this->tmp);
        }
    }

    #[DataProvider('targetLocales')]
    public function testTranslationKeepsKeysAndPlaceholders(string $locale): void
    {
        $source = $this->texts('de');
        foreach ($this->texts($locale) as $key => $text) {
            self::assertArrayHasKey($key, $source, "$locale.json: unbekannter Schlüssel");
            self::assertSame($this->placeholders($source[$key]), $this->placeholders($text), "$locale.json: Platzhalter in $key");
        }
    }

    /** @return iterable<array{string}> */
    public static function targetLocales(): iterable
    {
        yield ['en'];
        yield ['fr'];
        yield ['it'];
    }

    public function testNestedKeysFromWeblateAreRead(): void
    {
        $this->tmp = sys_get_temp_dir().'/mailtexte-'.bin2hex(random_bytes(4));
        mkdir($this->tmp.'/config/mail_templates', 0775, true);
        file_put_contents($this->tmp.'/config/mail_templates/de.json', '{"auth.verify_email":{"subject":"Betreff","html":{"headline":"Titel"}}}');
        file_put_contents($this->tmp.'/config/mail_templates/en.json', '{"auth":{"verify_email":{"subject":"Subject"}}}');

        self::assertSame(
            ['subject' => 'Subject', 'html' => ['headline' => 'Titel']],
            (new MailTemplateContentStore($this->tmp))->getTemplate('auth.verify_email', 'en'),
        );
    }

    /** @return array<string, string> Pfad => Text; flache und verschachtelte Schlüssel ergeben denselben Pfad */
    private function texts(string $locale): array
    {
        $data = json_decode((string) file_get_contents(\dirname(__DIR__, 3)."/config/mail_templates/$locale.json"), true, 512, \JSON_THROW_ON_ERROR);
        $texts = [];
        $walk = static function (array $node, string $prefix) use (&$walk, &$texts): void {
            foreach ($node as $key => $value) {
                \is_array($value) ? $walk($value, $prefix.$key.'.') : $texts[$prefix.$key] = $value;
            }
        };
        $walk($data, '');

        return $texts;
    }

    /** @return list<string> */
    private function placeholders(string $text): array
    {
        preg_match_all('/\{\{\s*(\w+)\s*\}\}/', $text, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);

        return $names;
    }
}
