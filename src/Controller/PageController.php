<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Controller;

use Catlyn\AiAssistantBundle\Security\AccessGuard;
use Catlyn\AiAssistantBundle\Security\CsrfGuard;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The assistant screen. Opened from the new Catlyn UI, or in a classic admin tab with ?embed=1.
 */
#[Route('/admin/catlyn/ai-assistant', name: 'catlyn_ai_assistant_')]
final class PageController extends AbstractController
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly CsrfGuard $csrf,
    ) {
    }

    #[Route('', name: 'page', methods: ['GET'])]
    public function page(Request $request): Response
    {
        $user = $this->access->denyUnlessAllowed($request);

        $response = $this->render('@CatlynAiAssistant/assistant.html.twig', [
            'embed' => $request->query->getBoolean('embed'),
            'csrf' => $this->csrf->token(),
            'adminCsrf' => $this->csrf->adminToken($request),
            'apiBase' => $this->generateUrl('catlyn_ai_assistant_page') . '/api',
            'canConfigure' => AccessGuard::canConfigure($user),
        ]);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");

        return $response;
    }
}
