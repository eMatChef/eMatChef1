<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Service\Help\HelpTextEditService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Bearbeitete Hilfetexte ohne Login: Die App legt sie über die ausgelieferten Texte, der GitHub-Workflow «Help edits» übernimmt sie
 * ins Repository. Enthält nur Hilfetexte, keine Personendaten.
 */
#[Route('/api/public/help-texts', name: 'api_public_help_texts_')]
final class PublicHelpTextController extends AbstractController
{
    public function __construct(private readonly HelpTextEditService $edits) {}

    #[Route('/edits', name: 'edits', methods: ['GET'])]
    public function edits(): JsonResponse
    {
        return new JsonResponse(['edits' => $this->edits->current()], 200, ['Cache-Control' => 'no-store']);
    }
}
