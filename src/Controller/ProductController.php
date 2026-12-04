<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProductController extends AbstractController
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    #[Route('/produits', name: 'app_product_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('product/index.html.twig', ['products' => $this->products->findPublished()]);
    }

    #[Route('/produits/{slug}', name: 'app_product_show', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $slug): Response
    {
        $product = $this->products->findPublishedBySlug($slug)
            ?? throw $this->createNotFoundException('Produit introuvable.');

        return $this->render('product/show.html.twig', ['product' => $product]);
    }
}
