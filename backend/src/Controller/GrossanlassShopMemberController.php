<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Grossanlass\GrossanlassOfferService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Shop eines Anlasses für angemeldete Besucher: wie der öffentliche Shop ({@see Public\PublicShopController}), zusätzlich mit den
 * internen Angeboten, die der Besucher sehen darf (eMatChef-weit, organisationsweit). Der Server prüft die Sichtbarkeit je Anfrage.
 */
#[AsController]
#[Route('/api/ga-shop', name: 'api_ga_shop_member_')]
final class GrossanlassShopMemberController
{
    public function __construct(private readonly GrossanlassOfferService $offers)
    {
    }

    #[Route('/{departmentId}', name: 'offers', requirements: ['departmentId' => '[A-Za-z0-9]{10,32}'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function offers(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn (): array => $this->offers->publicOffers($departmentId, false, $user));
    }

    #[Route('/{departmentId}/offers/{offerId}/reserve', name: 'reserve', requirements: ['departmentId' => '[A-Za-z0-9]{10,32}', 'offerId' => '[A-Za-z0-9]{10,32}'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function reserve(Request $request, string $departmentId, string $offerId, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->run(fn (): array => $this->offers->reserve($departmentId, $offerId, is_array($data) ? $data : [], $user), 201);
    }

    private function run(callable $fn, int $okStatus = 200): JsonResponse
    {
        try {
            return new JsonResponse($fn(), $okStatus, ['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, ['Cache-Control' => 'no-store']);
        }
    }
}
