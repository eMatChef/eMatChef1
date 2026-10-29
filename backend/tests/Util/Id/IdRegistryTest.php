<?php

declare(strict_types=1);

namespace App\Tests\Util\Id;

use App\Util\Id\IdRegistry;
use PHPUnit\Framework\TestCase;

class IdRegistryTest extends TestCase
{
    private const RULES = [IdRegistry::NONE, IdRegistry::CREATED, IdRegistry::BOOKING, IdRegistry::EVENT, IdRegistry::ACTIVITY];

    public function testEveryEntityClassIsRegisteredOrExcepted(): void
    {
        $entityClasses = [];
        foreach (glob(dirname(__DIR__, 3) . '/src/Entity/*.php') as $file) {
            $class = 'App\\Entity\\' . basename($file, '.php');
            self::assertTrue(class_exists($class), $class);
            $entityClasses[] = $class;
        }

        foreach ($entityClasses as $class) {
            $registered = IdRegistry::has($class);
            $excepted = in_array($class, IdRegistry::EXCEPTIONS, true);
            self::assertTrue($registered xor $excepted, sprintf('%s muss genau einmal im Register oder in den Ausnahmen stehen', $class));
        }

        $known = array_merge(array_keys(IdRegistry::all()), IdRegistry::EXCEPTIONS);
        sort($known);
        sort($entityClasses);
        self::assertSame($entityClasses, $known, 'Register und Ausnahmen nennen nur bestehende Entities');
        self::assertCount(147, IdRegistry::all());
        self::assertCount(19, IdRegistry::EXCEPTIONS);
    }

    public function testPrefixesAreUniqueAndFollowAreaScheme(): void
    {
        $prefixes = array_column(IdRegistry::all(), 0);
        self::assertSame(count($prefixes), count(array_unique($prefixes)));
        foreach ($prefixes as $prefix) {
            self::assertMatchesRegularExpression('/^[omawfgpsx][a-z]{2}$/', $prefix);
        }
        foreach (['gac', 'gcf', 'gma', 'gpf'] as $reserved) {
            self::assertNotContains($reserved, $prefixes, 'reserviertes Präfix ' . $reserved);
        }
    }

    public function testYearRulesAreKnown(): void
    {
        foreach (IdRegistry::all() as $class => [, $rule]) {
            self::assertContains($rule, self::RULES, $class);
        }
    }

    public function testSampleEntriesMatchDocumentation(): void
    {
        self::assertSame('mba', IdRegistry::prefixFor(\App\Entity\MaterialBatch::class));
        self::assertSame(IdRegistry::CREATED, IdRegistry::yearRuleFor(\App\Entity\MaterialBatch::class));
        self::assertSame(IdRegistry::BOOKING, IdRegistry::yearRuleFor(\App\Entity\AccountingBooking::class));
        self::assertSame(IdRegistry::EVENT, IdRegistry::yearRuleFor(\App\Entity\DepartmentGrossanlassPack::class));
        self::assertSame(IdRegistry::ACTIVITY, IdRegistry::yearRuleFor(\App\Entity\ActivityItem::class));
        self::assertSame(IdRegistry::NONE, IdRegistry::yearRuleFor(\App\Entity\DepartmentGrossanlassTask::class));
    }

    public function testUnknownClassThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdRegistry::prefixFor(\App\Entity\Membership::class);
    }
}
