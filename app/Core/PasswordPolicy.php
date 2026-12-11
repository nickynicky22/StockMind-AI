<?php
declare(strict_types=1);

namespace App\Core;

/**
 * PasswordPolicy — politique de complexité des mots de passe.
 *
 * Une seule règle, appliquée partout : création de compte, changement
 * volontaire et réinitialisation par un administrateur. Le mot de passe n'est
 * jamais journalisé ni renvoyé par l'API : seul le verdict (message d'erreur
 * ou null) circule.
 *
 * Ordre d'évaluation (le premier manquement signalé est le plus utile) :
 *   1. longueur minimale et maximale ;
 *   2. présence des quatre familles de caractères ;
 *   3. mot de passe trop répandu — après normalisation (minuscules, chiffres
 *      lus comme leurs lettres habituelles, ponctuation retirée), le mot de
 *      passe ne doit pas *contenir* l'un des mots de base connus. Une
 *      comparaison stricte ne détecterait rien : « Password2026! » n'est pas
 *      littéralement « password », il le contient ;
 *   4. absence de l'identifiant ou de l'adresse e-mail de l'utilisateur.
 *
 * Conséquence assumée : le mot de passe de démonstration fourni avec le projet
 * est refusé comme nouveau mot de passe, puisqu'il reprend le nom du produit.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    public const MAX_LENGTH = 200;

    /**
     * Mots de base interdits. Ils proviennent des listes publiques de mots de
     * passe les plus utilisés, ainsi que du vocabulaire du produit : un mot de
     * passe qui reprend « stockmind » n'est pas un secret.
     *
     * @var string[]
     */
    private const MOTS_BASES = [
        'password', 'passwd', 'motdepasse', 'azerty', 'qwerty', '123456',
        'administrateur', 'administrator', 'stockmind', 'letmein', 'changeme',
        'welcome', 'iloveyou',
    ];

    /**
     * Valide un mot de passe par rapport à la politique.
     *
     * @param string[] $contexte Éléments qui ne doivent pas apparaître dans le
     *                           mot de passe (identifiant, e-mail, prénom, nom)
     * @return string|null Message d'erreur explicite, ou null si conforme
     */
    public static function check(string $motDePasse, array $contexte = [], string $etiquette = 'nouveau mot de passe'): ?string
    {
        $longueur = mb_strlen($motDePasse);

        if ($longueur < self::MIN_LENGTH) {
            return "Le champ « {$etiquette} » doit contenir au moins " . self::MIN_LENGTH . ' caractères.';
        }

        if ($longueur > self::MAX_LENGTH) {
            return "Le champ « {$etiquette} » ne peut pas dépasser " . self::MAX_LENGTH . ' caractères.';
        }

        $familles = [
            'minuscule'         => preg_match('/[a-z]/', $motDePasse) === 1,
            'majuscule'         => preg_match('/[A-Z]/', $motDePasse) === 1,
            'chiffre'           => preg_match('/[0-9]/', $motDePasse) === 1,
            'caractère spécial' => preg_match('/[^A-Za-z0-9]/', $motDePasse) === 1,
        ];

        $manquantes = array_keys(array_filter($familles, static fn (bool $ok): bool => !$ok));
        if ($manquantes !== []) {
            return "Le champ « {$etiquette} » doit contenir au moins une " . implode(', une ', $manquantes) . '.';
        }

        $normalise = self::normaliser($motDePasse);
        foreach (self::MOTS_BASES as $mot) {
            if (str_contains($normalise, $mot)) {
                return 'Ce mot de passe reprend un mot trop courant : choisissez-en un autre.';
            }
        }

        foreach ($contexte as $element) {
            $element = mb_strtolower(trim((string) $element));
            if (mb_strlen($element) >= 3 && str_contains(mb_strtolower($motDePasse), $element)) {
                return "Le champ « {$etiquette} » ne doit pas contenir votre identifiant ni votre adresse e-mail.";
            }
        }

        return null;
    }

    /**
     * Réduit un mot de passe à sa forme comparable : minuscules, substitutions
     * usuelles des listes de mots de passe (« P4ssw0rd » → « password »), puis
     * suppression de tout ce qui n'est pas une lettre ou un chiffre.
     */
    private static function normaliser(string $motDePasse): string
    {
        $remplacements = [
            '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a',
            '5' => 's', '7' => 't', '8' => 'b', '@' => 'a', '$' => 's',
        ];

        $minuscule = strtr(mb_strtolower($motDePasse), $remplacements);

        return (string) preg_replace('/[^a-z0-9]/', '', $minuscule);
    }

    /** Description lisible de la politique, pour l'interface et la documentation. */
    public static function describe(): string
    {
        return 'Au moins ' . self::MIN_LENGTH
            . ' caractères, avec au moins une majuscule, une minuscule, un chiffre et un caractère spécial ;'
            . ' les mots de passe les plus courants et le nom du produit sont refusés.';
    }
}
