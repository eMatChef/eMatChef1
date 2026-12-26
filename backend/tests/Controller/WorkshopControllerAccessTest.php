<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\WorkshopController;
use App\Entity\Membership;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Werkstatt-API: fremde Departments sind gesperrt (vorher genügte ein Login). */
final class WorkshopControllerAccessTest extends TestCase
{
    public function testForeignDepartmentIsDeniedOwnAndAdminAllowed(): void
    {
        self::assertSame(403, $this->deny(member: false, admin: false)?->getStatusCode());
        self::assertNull($this->deny(member: true, admin: false));
        self::assertNull($this->deny(member: false, admin: true));
    }

    public function testListOfForeignDepartmentIsDenied(): void
    {
        $response = $this->controller(member: false, admin: false)
            ->list(Request::create('/api/workshop', 'GET', ['department_id' => 'dep-fremd']));

        self::assertSame(403, $response->getStatusCode());
    }

    private function deny(bool $member, bool $admin): ?JsonResponse
    {
        $method = new \ReflectionMethod(WorkshopController::class, 'denyUnlessDepartmentMember');
        $result = $method->invoke($this->controller($member, $admin), 'dep-1');

        return $result instanceof JsonResponse ? $result : null;
    }

    private function controller(bool $member, bool $admin): WorkshopController
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn('usr-1');
        $user->method('getRoles')->willReturn(['ROLE_USER']);
        $user->method('getUserIdentifier')->willReturn('usr-1');

        $repo = $this->createStub(EntityRepository::class);
        $repo->method('findOneBy')->willReturn($member ? $this->createStub(Membership::class) : null);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $admins = $this->createStub(AdminCapabilityChecker::class);
        $admins->method('canAdministerDepartment')->willReturn($admin);

        $controller = (new \ReflectionClass(WorkshopController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(WorkshopController::class, 'entityManager'))->setValue($controller, $em);
        (new \ReflectionProperty(WorkshopController::class, 'adminCapabilities'))->setValue($controller, $admins);

        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $controller->setContainer($container);

        return $controller;
    }
}
