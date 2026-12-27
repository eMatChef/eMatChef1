<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\Voter\SupplierCompanyVoter;
use App\Service\Supplier\SupplierApiKeyService;
use App\Service\Supplier\SupplierCompanyAccessService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Zugriffsschlüssel der Firmen-API verwalten; nur Firmen-Admin einer Reparaturfirma. */
#[Route('/api/supplier-companies/{companyId}/api-keys', name: 'api_supplier_api_keys_')]
#[IsGranted('ROLE_USER')]
#[IsGranted(SupplierCompanyVoter::ACCESS, subject: 'companyId')]
class SupplierApiKeyController extends AbstractController
{
    public function __construct(
        private SupplierApiKeyService $keys,
        private SupplierCompanyAccessService $accessService,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(string $companyId): JsonResponse
    {
        return $this->guard($companyId, fn (): JsonResponse => new JsonResponse(['keys' => $this->keys->list($companyId)]));
    }

    /** Body: {name}. Die Antwort enthält den Schlüssel einmalig im Klartext. */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(string $companyId, Request $request): JsonResponse
    {
        return $this->guard($companyId, function (User $user) use ($companyId, $request): JsonResponse {
            $data = json_decode($request->getContent(), true);
            $name = \is_array($data) && \is_string($data['name'] ?? null) ? $data['name'] : '';

            return new JsonResponse(
                $this->keys->create($this->accessService->requireRepairsAccess($user, $companyId), $user, $name),
                201,
                ['Cache-Control' => 'no-store'],
            );
        });
    }

    #[Route('/{keyId}', name: 'revoke', methods: ['DELETE'])]
    public function revoke(string $companyId, string $keyId): JsonResponse
    {
        return $this->guard($companyId, function () use ($companyId, $keyId): JsonResponse {
            $this->keys->revoke($companyId, $keyId);

            return new JsonResponse(['keys' => $this->keys->list($companyId)]);
        });
    }

    /** @param callable(User): JsonResponse $action */
    private function guard(string $companyId, callable $action): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$this->accessService->isCompanyAdmin($user, $companyId)) {
            return new JsonResponse(['error' => 'Nur Firmen-Admin darf Zugriffsschlüssel verwalten'], 403);
        }
        try {
            $this->accessService->requireRepairsAccess($user, $companyId);

            return $action($user);
        } catch (AccessDeniedHttpException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }
}
