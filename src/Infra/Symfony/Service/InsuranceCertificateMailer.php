<?php

declare(strict_types=1);

namespace Infra\Symfony\Service;

use Doctrine\ORM\EntityManagerInterface;
use Domain\MemberShip\InsuranceCertificate;
use Domain\MemberShip\Service\PdfInsurance;
use Infra\Symfony\Persistance\Doctrine\Entity\MemberShip;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Génère le PDF d'attestation de mutuelle et l'envoie par email au membre.
 */
final class InsuranceCertificateMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%app.sender_address%')] private readonly string $senderAddress,
        #[Autowire('%app.sender_name%')] private readonly string $senderName,
    ) {
    }

    /**
     * @return array{filename: string, content: string}
     */
    public function render(MemberShip $memberShip): array
    {
        if ($reason = InsuranceCertificate::blockingReason($memberShip)) {
            throw new \DomainException($reason);
        }

        $filename = $memberShip->getPdfFileName('Attestation mutuelle');
        $pdf = PdfInsurance::createDocument($memberShip);
        // Généré en mémoire : pas de document nominatif écrit sur le disque.
        $content = $pdf->Output($filename, 'S');
        $pdf->freeResources();

        return ['filename' => $filename, 'content' => $content];
    }

    /**
     * Envoie l'attestation et enregistre la date d'envoi.
     *
     * @param bool $force renvoyer même si elle a déjà été envoyée
     *
     * @throws \DomainException si l'envoi est impossible (non payé, donnée manquante, déjà envoyée…)
     */
    public function send(MemberShip $memberShip, bool $force = false): void
    {
        if ($memberShip->isInsuranceSent() && !$force) {
            throw new \DomainException(sprintf('Déjà envoyée le %s', $memberShip->getInsuranceSentAt()->format('d/m/Y')));
        }
        if ($reason = InsuranceCertificate::sendBlockingReason($memberShip)) {
            throw new \DomainException($reason);
        }

        $member = $memberShip->getMember();
        $document = $this->render($memberShip);

        $email = (new TemplatedEmail())
            ->from(new Address($this->senderAddress, $this->senderName))
            ->to(new Address($member->getEmail(), trim($member->getFirstname().' '.$member->getLastname())))
            ->replyTo(new Address($this->senderAddress, $this->senderName))
            ->subject(sprintf('Attestation de mutuelle – %s %s – %s', $member->getFirstname(), $member->getLastname(), $memberShip->getClubYear()))
            ->htmlTemplate('emails/insurance_certificate.html.twig')
            ->context([
                'memberShip' => $memberShip,
                'member' => $member,
                'insurerLabel' => InsuranceCertificate::insurerLabel($member->getInsurer()),
            ])
            ->attach($document['content'], $document['filename'], 'application/pdf');

        $this->mailer->send($email);

        $memberShip->setInsuranceSentAt(new \DateTime());
        $this->entityManager->flush();
    }
}
