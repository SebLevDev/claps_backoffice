<?php

declare(strict_types=1);

namespace Infra\Symfony\Controller;

use Infra\Symfony\Persistance\Doctrine\Entity\ClothesPiece;
use Infra\Symfony\Persistance\Doctrine\Repository\ClothesPieceRepository;
use Infra\Symfony\Persistance\Doctrine\Repository\ClothesTypeRepository;
use Infra\Symfony\Persistance\Doctrine\Repository\SectionRepository;
use Infra\Symfony\Utils\CountryChoices;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/clothes/pieces')]
class ClothesPieceController extends BaseController
{
    #[Route('/', name:'app_clothes_piece_index')]
    public function indexAction(
        ClothesPieceRepository $clothesPieceRepository,
        ClothesTypeRepository $clothesTypeRepository,
        SectionRepository $sectionRepository,
    ): Response {
        return $this->render('member/clothespiece/index.html.twig', [
            'pieces' => $clothesPieceRepository->filterAll($this->getSqlParameterBag()),
            'countries' => CountryChoices::fromIsoCodes($clothesPieceRepository->getCountryList()),
            'types' => $clothesTypeRepository->getChoicesGroupedByCategory(),
            'sections' => $sectionRepository->findBy([], ['id' => 'ASC']),
            'breadcrumb' => null,
        ]);
    }

    #[Route('/{id}', name:'app_clothes_piece_show', requirements: ['id' => '\d+'])]
    public function showAction(ClothesPiece $piece): Response
    {
        $costumes = [];
        foreach ($piece->getClothesCostumePieces() as $costumePiece) {
            $costume = $costumePiece->getCostume();
            $costumes[$costume->getId()] = $costume;
        }
        usort($costumes, static fn ($a, $b) => [$a->getCountry(), $a->getName()] <=> [$b->getCountry(), $b->getName()]);

        return $this->render('member/clothespiece/show.html.twig', [
            'piece' => $piece,
            'costumes' => $costumes,
        ]);
    }
}
