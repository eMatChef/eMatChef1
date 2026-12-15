<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Help\HelpTextEditService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Hilfetexte bearbeiten: nur mit `ROLE_HELPEDITOR` (gesetzt durch Org-/Suborg-Chef) oder als Superadmin. */
#[Route('/api/help-texts', name: 'api_help_texts_')]
final class HelpTextController extends AbstractController
{
    public function __construct(private readonly HelpTextEditService $edits) {}

    #[Route('/edits', name: 'save', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function save(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        $data = json_decode($request->getContent(), true);
        $changes = \is_array($data) && \is_array($data['changes'] ?? null) ? array_values($data['changes']) : null;
        if ($changes === null) {
            return new JsonResponse(['error' => 'changes fehlt'], 400);
        }
        try {
            $saved = $this->edits->save($user, $changes);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse(['saved' => $saved, 'edits' => $this->edits->current()]);
    }

    #[Route('/history', name: 'history', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function history(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || !HelpTextEditService::canEdit($user)) {
            return new JsonResponse(['error' => 'Hilfe bearbeiten ist für dieses Konto nicht freigeschaltet'], 403);
        }
        $file = (string) $request->query->get('file', '');
        $key = (string) $request->query->get('key', '');
        try {
            $this->edits->validate($file, $key, $file === 'app' ? 'x' : '');
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        return new JsonResponse(['history' => $this->edits->history($file, $key)]);
    }
}
