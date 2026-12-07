<?php

declare(strict_types=1);

namespace Infra\Symfony\Controller;

use Infra\Symfony\Form\Type\ChangePasswordType;
use Infra\Symfony\Form\Type\UserEditType;
use Infra\Symfony\Persistance\Doctrine\Entity\Member;
use Infra\Symfony\Persistance\Doctrine\Entity\MemberShip;
use Infra\Symfony\Persistance\Doctrine\Entity\User;
use Infra\Symfony\Persistance\Doctrine\Repository\MemberFamilyRepository;
use Infra\Symfony\Persistance\Doctrine\Repository\MemberRepository;
use Infra\Symfony\Service\InsuranceCertificateMailer;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[Route('/profile')]
#[IsGranted('ROLE_USER')]
class UserController extends BaseController
{
    #[Route('/', name:'app_user_show', methods: [Request::METHOD_GET])]
    public function show(MemberRepository $memberRepository, MemberFamilyRepository $familyRepository): Response
    {
        [$familyMembers, $families] = $this->getAccountMembers($memberRepository, $familyRepository);

        return $this->render('member/user/show.html.twig', [
            'user' => $this->getUser(),
            'familyMembers' => $familyMembers,
            'families' => $families,
        ]);
    }

    /**
     * Téléchargement de l'attestation de mutuelle d'une affiliation,
     * uniquement pour un membre rattaché au compte connecté.
     */
    #[Route('/insurance/{id}', name:'app_user_insurance_download', requirements: ['id' => '\d+'], methods: [Request::METHOD_GET])]
    public function downloadInsurance(
        MemberShip $memberShip,
        MemberRepository $memberRepository,
        MemberFamilyRepository $familyRepository,
        InsuranceCertificateMailer $insuranceCertificate,
    ): Response {
        [$familyMembers] = $this->getAccountMembers($memberRepository, $familyRepository);
        $allowedIds = array_map(static fn (Member $m) => $m->getId(), $familyMembers);
        if (!in_array($memberShip->getMember()->getId(), $allowedIds, true)) {
            throw $this->createNotFoundException();
        }

        try {
            $document = $insuranceCertificate->render($memberShip);
        } catch (\DomainException $e) {
            $this->addFlash('danger', 'Attestation indisponible : '.$e->getMessage().'.');

            return $this->redirectToRoute('app_user_show');
        }

        return new Response($document['content'], Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $document['filename'],
                (new AsciiSlugger())->slug(pathinfo($document['filename'], PATHINFO_FILENAME)).'.pdf',
            ),
        ]);
    }

    /**
     * Membres (et familles) rattachés au compte connecté, via l'email du compte.
     *
     * @return array{0: Member[], 1: iterable}
     */
    private function getAccountMembers(MemberRepository $memberRepository, MemberFamilyRepository $familyRepository): array
    {
        /** @var User $user */
        $user = $this->getUser();
        $families = [];
        $familyMembers = [];
        $member = $memberRepository->findOneByEmail($user->getEmail());
        if ($member) {
            $families = $member->getFamilies();
            $familyMembers[] = $member;
        } elseif ($family = $familyRepository->findOneByEmail($user->getEmail())) {
            $families[] = $family;
        }

        foreach ($families as $family) {
            $familyMembers = array_merge($familyMembers, $memberRepository->findByFamily($family));
        }

        $unique = [];
        foreach ($familyMembers as $familyMember) {
            $unique[$familyMember->getId()] = $familyMember;
        }

        return [array_values($unique), $families];
    }

    #[Route('/edit', name:'user_edit', methods: [Request::METHOD_GET, Request::METHOD_POST])]
    public function edit(Request $request): Response
    {
        $user = $this->getUser();

        $form = $this->createForm(UserEditType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->getEntityManager()->flush();

            $this->addFlash('success', 'user.updated_successfully');

            return $this->redirectToRoute('user_edit');
        }

        return $this->render('member/user/edit.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/change-password', name:'user_change_password', methods: [Request::METHOD_GET, Request::METHOD_POST])]
    public function changePassword(Request $request, UserPasswordHasherInterface $hasher): Response
    {
        /** @var PasswordAuthenticatedUserInterface $user */
        $user = $this->getUser();

        $form = $this->createForm(ChangePasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('newPassword')->getData()));

            $this->getEntityManager()->flush();

            return $this->redirectToRoute('security_logout');
        }

        return $this->render('member/user/change_password.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}
