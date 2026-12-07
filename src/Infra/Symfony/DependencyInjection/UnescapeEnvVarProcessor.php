<?php

declare(strict_types=1);

namespace Infra\Symfony\DependencyInjection;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/**
 * %env(unescape:FOO)% : retire les antislashs d'échappement qu'un hébergeur
 * (Coolify) peut ajouter devant les apostrophes et guillemets d'une variable,
 * ex. « Clap\'Sabots » → « Clap'Sabots ».
 */
final class UnescapeEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        $value = (string) $getEnv($name);

        // Retire aussi les guillemets englobants éventuels ("Clap'Sabots")
        $value = trim(stripslashes($value));
        if (strlen($value) >= 2 && $value[0] === $value[-1] && in_array($value[0], ['"', "'"], true)) {
            $value = substr($value, 1, -1);
        }

        return $value;
    }

    public static function getProvidedTypes(): array
    {
        return ['unescape' => 'string'];
    }
}
