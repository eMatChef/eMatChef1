<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\User;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Rollenprüfung der schreibenden GA-Routen (A19): Jede schreibende Route unter `/api/departments/{id}/grossanlass` wird mit
 * einem einfachen Mitglied (Rolle `u`) und leerer Nutzlast aufgerufen. Antwortet sie erfolgreich (2xx), ist sie für jedes
 * Mitglied offen: das ist nur erlaubt, wenn sie in OPEN_FOR_MEMBERS steht (bewusst für alle Mitglieder gedacht).
 * Antworten 400/404 zählen nicht: dort ist die Rechteprüfung dem Nachschlagen vorgelagert oder folgt nach der Validierung;
 * die Rollen je Aktion prüfen die Integrationstests der Module. Eine neue offene Route lässt den Test fehlschlagen.
 */
final class GrossanlassWriteRoutesRoleAuditTest extends TestCase
{
    private const D = 'deptsa000001';
    private const MEMBER = 'ushsa000000u';

    /**
     * Schreibende Routen, die für ein einfaches Mitglied mit leerer Nutzlast erfolgreich (2xx) antworten (Stand 2026-10-29).
     * Neue Einträge nur mit Begründung.
     *
     * @var list<string>
     */
    private const OPEN_FOR_MEMBERS = [
        // Jede Person trennt ihr eigenes Postfach (Entscheid PO 2026-10-29).
        'api_grossanlass_gmail_disconnect',
        // Vorschau der Serienmail: rendert nur, speichert nichts.
        'api_grossanlass_gmail_preview',
        'api_grossanlass_gmail_preview_batch',
    ];

    public function testNoWriteRouteIsOpenForAPlainMemberWithoutDecision(): void
    {
        $open = [];
        $this->withKernel(function (RouterInterface $router, $container, EntityManagerInterface $em, Department $department) use (&$open): void {
            foreach ($router->getRouteCollection() as $name => $route) {
                $path = $route->getPath();
                $methods = array_diff($route->getMethods(), ['GET', 'HEAD', 'OPTIONS']);
                if ($methods === [] || !str_starts_with($path, '/api/departments/{departmentId}/grossanlass')) {
                    continue;
                }
                [$class, $method] = array_pad(explode('::', (string) $route->getDefault('_controller'), 2), 2, '');
                if ($class === '' || $method === '' || !$container->has($class)) {
                    continue;
                }
                $status = $this->call($container, $em, $class, $method, $path, $department);
                if ($status !== null && $status >= 200 && $status < 300) {
                    $open[] = $name . ' [' . implode('|', $methods) . '] ' . $path . ' -> ' . ($status ?? 'exception');
                }
            }
        });

        sort($open);
        $unexpected = array_values(array_filter($open, static function (string $line): bool {
            foreach (self::OPEN_FOR_MEMBERS as $allowed) {
                if (str_starts_with($line, $allowed . ' ')) {
                    return false;
                }
            }

            return true;
        }));
        file_put_contents(sys_get_temp_dir() . '/ga-open-write-routes.txt', implode("\n", $open));
        self::assertSame([], $unexpected, "Schreibende Routen, die für ein einfaches Mitglied erfolgreich sind:\n" . implode("\n", $unexpected));
    }

    private function call($container, EntityManagerInterface $em, string $class, string $method, string $path, Department $department): ?int
    {
        $controller = $container->get($class);
        $user = $em->find(User::class, self::MEMBER);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $bag = new Container();
        $bag->set('security.token_storage', $tokens);
        if (method_exists($controller, 'setContainer')) {
            $controller->setContainer($bag);
        }

        $args = [];
        foreach ((new \ReflectionMethod($controller, $method))->getParameters() as $param) {
            $type = $param->getType() instanceof \ReflectionNamedType ? $param->getType()->getName() : '';
            $args[] = match (true) {
                $type === Request::class => new Request([], [], [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}'),
                $type === User::class => $user,
                $type === 'string' => $param->getName() === 'departmentId' ? $department->getId() : 'zzzzzzzzzzzz',
                $type === 'int' => 1,
                $param->isOptional() => $param->getDefaultValue(),
                default => null,
            };
        }

        try {
            $response = $controller->{$method}(...$args);
        } catch (AccessDeniedException) {
            return 403;
        } catch (\Throwable) {
            return null;
        }

        return $response instanceof Response ? $response->getStatusCode() : null;
    }

    private function withKernel(callable $test): void
    {
        $url = GrossanlassStaffingIntegrationTest::url();
        $controllers = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Controller/Grossanlass*Controller.php') ?: [] as $file) {
            $controllers[] = 'App\\Controller\\' . basename($file, '.php');
        }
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
                $department = $em->find(Department::class, self::D);
                $test($c->get('router.default'), $c, $em, $department);
            } finally {
                $conn->rollBack();
            }
        }, $url, [...$controllers, 'router.default']);
    }
}
