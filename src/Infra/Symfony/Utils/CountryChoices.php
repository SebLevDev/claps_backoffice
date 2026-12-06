<?php

declare(strict_types=1);

namespace Infra\Symfony\Utils;

use Symfony\Component\Intl\Countries;

final class CountryChoices
{
    /**
     * Transforme une liste de codes ISO en choix [code => nom du pays], triés par nom.
     *
     * @param array<int, string|null> $isoCodes
     *
     * @return array<string, string>
     */
    public static function fromIsoCodes(array $isoCodes): array
    {
        $choices = [];
        foreach (array_unique(array_filter($isoCodes)) as $iso) {
            $choices[$iso] = Countries::exists($iso) ? Countries::getName($iso) : $iso;
        }
        asort($choices, SORT_LOCALE_STRING);

        return $choices;
    }
}
