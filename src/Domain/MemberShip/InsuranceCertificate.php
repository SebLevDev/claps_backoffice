<?php

declare(strict_types=1);

namespace Domain\MemberShip;

use Infra\Symfony\Persistance\Doctrine\Entity\MemberShip;

/**
 * Règles métier de l'attestation de mutuelle (remboursement de la cotisation).
 */
final class InsuranceCertificate
{
    /** Attestation déjà envoyée par email */
    public const STATUS_SENT = 'sent';
    /** En ordre de paiement, attestation générable, pas encore envoyée */
    public const STATUS_TO_SEND = 'to_send';
    /** Cotisation pas encore payée */
    public const STATUS_UNPAID = 'unpaid';
    /** Payé mais une donnée manque (mutuelle, adresse, email…) */
    public const STATUS_INCOMPLETE = 'incomplete';

    /** Mutuelles pour lesquelles un formulaire est disponible (voir PdfInsurance). */
    public const INSURERS = [
        'PARTENA' => 'PartenaMut',
        'MC' => 'Mutualité Chrétienne',
        'SOLIDARIS' => 'Mutualité Solidaris',
        'MN' => 'Mutualité Neutre',
    ];

    /**
     * Raison pour laquelle l'attestation ne peut pas être générée, null si tout est en ordre.
     */
    public static function blockingReason(MemberShip $memberShip): ?string
    {
        $member = $memberShip->getMember();

        if (!$memberShip->isPaid()) {
            return 'Cotisation non payée';
        }
        if (null === $member->getInsurer() || '' === $member->getInsurer()) {
            return 'Mutuelle non renseignée';
        }
        if (!isset(self::INSURERS[$member->getInsurer()])) {
            return sprintf('Mutuelle « %s » non prise en charge', $member->getInsurer());
        }
        if (in_array($member->getInsurer(), ['PARTENA', 'MC', 'MN'], true) && !self::hasAddress($memberShip)) {
            return 'Adresse du membre manquante';
        }
        if ('MC' === $member->getInsurer() && null === $member->getBirthdate()) {
            return 'Date de naissance manquante';
        }

        return null;
    }

    /**
     * Raison pour laquelle l'attestation ne peut pas être envoyée par email, null si possible.
     */
    public static function sendBlockingReason(MemberShip $memberShip): ?string
    {
        if ($reason = self::blockingReason($memberShip)) {
            return $reason;
        }
        $email = $memberShip->getMember()->getEmail();
        if (null === $email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Email du membre manquant ou invalide';
        }

        return null;
    }

    public static function status(MemberShip $memberShip): string
    {
        if ($memberShip->isInsuranceSent()) {
            return self::STATUS_SENT;
        }
        if (!$memberShip->isPaid()) {
            return self::STATUS_UNPAID;
        }

        return null === self::sendBlockingReason($memberShip) ? self::STATUS_TO_SEND : self::STATUS_INCOMPLETE;
    }

    public static function insurerLabel(?string $insurer): string
    {
        return self::INSURERS[$insurer] ?? (string) $insurer;
    }

    private static function hasAddress(MemberShip $memberShip): bool
    {
        try {
            $address = $memberShip->getMember()->getAddress();
        } catch (\TypeError) {
            return false; // getAddress() est typé non-null mais la relation peut être vide
        }

        return null !== $address && '' !== trim($address->getFirstLine());
    }
}
