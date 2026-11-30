<?php

declare(strict_types=1);

namespace Infra\Symfony\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Adds a honeypot field and a render timestamp to forms built with the "anti_spam" option.
 * Use AntiSpamChecker::isSpam() in the controller to detect bot submissions.
 */
final class AntiSpamFormTypeExtension extends AbstractTypeExtension
{
    public const HONEYPOT_FIELD = 'website';
    public const TIMESTAMP_FIELD = 'rendered_at';

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('anti_spam', false);
        $resolver->setAllowedTypes('anti_spam', 'bool');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['anti_spam']) {
            return;
        }

        $builder
            // Invisible to humans, but bots tend to fill every field.
            ->add(self::HONEYPOT_FIELD, TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Ne pas remplir ce champ',
                'attr' => ['autocomplete' => 'off', 'tabindex' => '-1'],
                'row_attr' => [
                    'aria-hidden' => 'true',
                    'style' => 'position:absolute!important;left:-10000px!important;top:auto;width:1px;height:1px;overflow:hidden;',
                ],
            ])
            // Render time; on submit it is replaced by the posted value.
            ->add(self::TIMESTAMP_FIELD, HiddenType::class, [
                'mapped' => false,
                'data' => (string) time(),
            ])
        ;
    }
}
