<?php

declare(strict_types=1);

namespace App\Tests\Util\Id;

use App\Entity\Activity;
use App\Util\Id\IdRegistry;
use App\Util\Id\IdYearResolver;
use PHPUnit\Framework\TestCase;

/**
 * Jede Entity mit Jahresregel «Anlass» bzw. «Aktivität» erreicht über Getter
 * ihr Department bzw. ihre Aktivität (sonst scheitert die ID-Vergabe zur Laufzeit).
 */
class IdYearResolverReachabilityTest extends TestCase
{
    public function testEventAndActivityEntitiesReachTheirSource(): void
    {
        $resolver = new \ReflectionClass(IdYearResolver::class);
        $parentGetters = $resolver->getConstant('PARENT_GETTERS');
        $parentIds = $resolver->getConstant('PARENT_IDS');

        foreach (IdRegistry::all() as $class => [, $rule]) {
            if ($rule === IdRegistry::EVENT) {
                self::assertTrue($this->reaches($class, $parentGetters, $parentIds, fn (string $c) => method_exists($c, 'getDepartmentId') || method_exists($c, 'getHostDepartmentId')), $class . ' erreicht kein Department');
            }
            if ($rule === IdRegistry::ACTIVITY) {
                self::assertTrue($this->reaches($class, $parentGetters, $parentIds, fn (string $c) => $c === Activity::class), $class . ' erreicht keine Aktivität');
            }
        }
    }

    private function reaches(string $class, array $getters, array $ids, callable $ok, int $depth = 0): bool
    {
        if ($ok($class)) {
            return true;
        }
        if ($depth >= 4) {
            return false;
        }
        $next = [];
        foreach ($getters as $getter) {
            if (method_exists($class, $getter)) {
                $type = (new \ReflectionMethod($class, $getter))->getReturnType();
                if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                    $next[] = $type->getName();
                }
            }
        }
        if (isset($ids[$class])) {
            $next[] = $ids[$class][1];
        }
        foreach ($next as $parent) {
            if ($this->reaches($parent, $getters, $ids, $ok, $depth + 1)) {
                return true;
            }
        }

        return false;
    }
}
