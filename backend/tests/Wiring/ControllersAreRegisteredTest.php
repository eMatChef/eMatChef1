<?php

declare(strict_types=1);

namespace App\Tests\Wiring;

use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Ein Controller mit Route, der weder AbstractController erweitert noch `#[AsController]` trägt, ist im Container nicht als
 * Controller registiert: die Route antwortet erst im Betrieb mit 500 («cannot be fetched from the container because it is private»).
 */
final class ControllersAreRegisteredTest extends TestCase
{
    public function testEveryRoutedControllerIsRegisteredAsController(): void
    {
        $unregistered = [];
        foreach ((new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src/Controller'))) as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $class = 'App\\Controller\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(dirname(__DIR__, 2) . '/src/Controller/')));
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || !str_contains((string) file_get_contents($file->getPathname()), '#[Route(')) {
                continue;
            }
            if (!$reflection->isSubclassOf(AbstractController::class) && $reflection->getAttributes(AsController::class) === []) {
                $unregistered[] = $class;
            }
        }

        self::assertSame([], $unregistered);
    }
}
