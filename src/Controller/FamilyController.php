<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\InstrumentFamilyRepository;
use App\Repository\MenuRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FamilyController extends AbstractController
{
    public function __construct(
        private readonly InstrumentFamilyRepository $families,
        private readonly MenuRepository $menus,
    ) {
    }

    #[Route('/familles/{slug}', name: 'app_family_show', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $slug): Response
    {
        $family = $this->families->findPublishedWithInstruments($slug)
            ?? throw $this->createNotFoundException('Famille introuvable.');

        return $this->render('family/show.html.twig', [
            'family' => $family,
            'menuSlug' => $this->menus->findPublishedSlugByFamily($family),
        ]);
    }
}
