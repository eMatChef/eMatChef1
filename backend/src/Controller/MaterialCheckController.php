<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Membership;
use App\Entity\User;
use App\Service\Material\MaterialCheckService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Letzte Kontrolle je Kiste und Kombo eines Departments. */
class MaterialCheckController extends AbstractController
{
    #[Route('/api/material-checks', name: 'api_material_checks', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function __invoke(Request $request, EntityManagerInterface $entityManager, MaterialCheckService $checks): JsonResponse
    {
        $departmentId = $request->query->getString('department_id');
        $user = $this->getUser();
        if (!$user instanceof User || $entityManager->getRepository(Membership::class)->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]) === null) {
            return new JsonResponse(['error' => 'Kein Zugriff auf dieses Department'], 403);
        }

        return new JsonResponse(['checks' => $checks->latest($departmentId)]);
    }
}
