<?php

declare(strict_types=1);

namespace Infra\Symfony\Controller;

use Infra\Symfony\Persistance\Doctrine\Entity\ClothesCostume;
use Infra\Symfony\Persistance\Doctrine\Repository\ClothesCostumeRepository;
use Infra\Symfony\Persistance\Doctrine\Repository\ClothesTypeRepository;
use Infra\Symfony\Utils\CountryChoices;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/clothes/costumes')]
class ClothesCostumeController extends BaseController
{
    #[Route('/', name:'app_clothes_costume_index')]
    public function indexAction(
        ClothesCostumeRepository $clothesCostumeRepository,
        ClothesTypeRepository $clothesTypeRepository,
    ): Response {
        return $this->render('member/clothescostume/index.html.twig', [
            'costumes' => $clothesCostumeRepository->filterAll($this->getSqlParameterBag()),
            'countries' => CountryChoices::fromIsoCodes($clothesCostumeRepository->getCountryList()),
            'types' => $clothesTypeRepository->getChoicesGroupedByCategory(inCostumes: true),
            'breadcrumb' => null,
        ]);
    }

    #[Route('/{id}', name:'app_clothes_costume_show', requirements: ['id' => '\d+'])]
    public function showAction(ClothesCostume $costume): Response
    {
        // Pièces triées par catégorie (Sous-vêtements, Sur-vêtements…) puis type, puis nom
        $pieces = [];
        foreach ($costume->getClothesCostumePieces() as $costumePiece) {
            $pieces[] = $costumePiece->getPiece();
        }
        usort($pieces, static fn ($a, $b) => [
            (string) $a->getClotheType()?->getType(), (string) $a->getClotheType(), $a->getName(),
        ] <=> [
            (string) $b->getClotheType()?->getType(), (string) $b->getClotheType(), $b->getName(),
        ]);

        return $this->render('member/clothescostume/show.html.twig', [
            'costume' => $costume,
            'pieces' => $pieces,
        ]);
    }
}
