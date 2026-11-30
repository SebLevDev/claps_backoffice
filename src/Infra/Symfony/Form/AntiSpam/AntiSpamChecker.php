<?php

declare(strict_types=1);

namespace Infra\Symfony\Form\AntiSpam;

use Infra\Symfony\Form\Extension\AntiSpamFormTypeExtension;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;

final class AntiSpamChecker
{
    /** Humans need more than a few seconds to fill a contact form. */
    private const MIN_FILL_SECONDS = 3;

    public function __construct(private readonly LoggerInterface $logger) {}

    public function isSpam(FormInterface $form): bool
    {
        if (!$form->has(AntiSpamFormTypeExtension::HONEYPOT_FIELD)) {
            return false;
        }

        $honeypot = $form->get(AntiSpamFormTypeExtension::HONEYPOT_FIELD)->getData();
        if (null !== $honeypot && '' !== trim((string) $honeypot)) {
            $this->logger->info('Spam blocked: honeypot filled', ['form' => $form->getName()]);

            return true;
        }

        $renderedAt = $form->get(AntiSpamFormTypeExtension::TIMESTAMP_FIELD)->getData();
        if (!is_numeric($renderedAt) || (time() - (int) $renderedAt) < self::MIN_FILL_SECONDS) {
            $this->logger->info('Spam blocked: missing or too fast submission', ['form' => $form->getName()]);

            return true;
        }

        return false;
    }
}
