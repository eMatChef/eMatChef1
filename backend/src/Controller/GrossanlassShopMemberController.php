<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Grossanlass\GrossanlassOfferService;
use App\Service\Shop\ShopCartService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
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
    public function __construct(private readonly GrossanlassOfferService $offers, private readonly ShopCartService $cart)
    {
    }

    #[Route('/{departmentId}', name: 'offers', requirements: ['departmentId' => '[A-Za-z0-9]{10,32}'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function offers(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn (): array => $this->offers->publicOffers($departmentId, false, $user));
    }

    /** Warenkorb des Browsers für Angemeldete ohne Shop-Recht in einem Department, siehe {@see Public\PublicShopController::cart()}. */
    #[Route('/cart', name: 'cart', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function cart(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->run(fn (): array => ['shops' => $this->cart->shops(ShopCartService::browserLines($data['items'] ?? null), $user)]);
    }

    #[Route('/checkout', name: 'checkout', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function checkout(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->run(fn (): array => ['results' => $this->cart->checkout(\is_array($data) ? $data : [], null, $user, ShopCartService::browserLines($data['items'] ?? null))]);
    }

    private function run(callable $fn): JsonResponse
    {
        try {
            return new JsonResponse($fn(), 200, ['Cache-Control' => 'no-store']);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode(), ['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, ['Cache-Control' => 'no-store']);
        }
    }
}
