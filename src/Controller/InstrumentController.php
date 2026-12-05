<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\InstrumentRepository;
use App\Repository\MenuRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class InstrumentController extends AbstractController
{
    public function __construct(
        private readonly InstrumentRepository $instruments,
        private readonly MenuRepository $menus,
    ) {
    }

    #[Route('/instruments/{slug}', name: 'app_instrument_show', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $slug): Response
    {
        // 404 aussi si la famille de l'instrument n'est pas publiée (requête du repository).
        $instrument = $this->instruments->findPublishedWithProducts($slug)
            ?? throw $this->createNotFoundException('Instrument introuvable.');

        $family = $instrument->getFamily();

        return $this->render('instrument/show.html.twig', [
            'instrument' => $instrument,
            'menuSlug' => null !== $family ? $this->menus->findPublishedSlugByFamily($family) : null,
        ]);
    }
}
