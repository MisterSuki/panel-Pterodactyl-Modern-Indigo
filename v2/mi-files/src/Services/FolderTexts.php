<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Services;

use Closure;

/**
 * The texts of the page of a shared folder in French: the page is outside of the panel, so the translator of mi-lang
 * does not run there. The language is the one of the person signed in, else the one of the browser.
 */
final class FolderTexts
{
    private const array FR = [
        'html-lang' => 'fr',
        'Shared folder' => 'Dossier partagé',
        'Shared by' => 'Partagé par',
        'file' => 'fichier',
        'files' => 'fichiers',
        'Download' => 'Télécharger',
        'This folder is empty.' => 'Ce dossier est vide.',
    ];

    /** @return Closure(string): string */
    public static function for(?string $userLanguage, ?string $browserLanguage): Closure
    {
        $language = $userLanguage ?: ($browserLanguage ?: (string) config('app.locale', 'en'));
        $french = str_starts_with(mb_strtolower($language), 'fr');

        return fn (string $text): string => $french ? (self::FR[$text] ?? $text) : ($text === 'html-lang' ? 'en' : $text);
    }
}
