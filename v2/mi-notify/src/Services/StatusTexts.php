<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Services;

use Closure;

/**
 * The texts of the public status page in French: the page is outside of the panel, so the translator of mi-lang does
 * not run there. The language is the one of the person signed in, else the one of the browser.
 */
final class StatusTexts
{
    private const array FR = [
        'html-lang' => 'fr',
        '24 hours ago' => 'Il y a 24 heures',
        'Admin' => 'Admin',
        'All systems are working' => 'Tous les services fonctionnent',
        'Announcements' => 'Annonces',
        'Availability over 7 days' => 'Disponibilité sur 7 jours',
        'Cut for a moment' => 'Coupé un moment',
        'Game servers' => 'Serveurs de jeu',
        'In progress' => 'En cours',
        'Incident' => 'Incident',
        'Information' => 'Information',
        'Last 24 hours' => 'Dernières 24 heures',
        'Last 7 days' => '7 derniers jours',
        'Maintenance' => 'Maintenance',
        'Maintenance in progress' => 'Maintenance en cours',
        'No announcement at the moment.' => 'Aucune annonce pour le moment.',
        'No data' => 'Pas de données',
        'No problem is known at the moment.' => 'Aucun problème connu pour le moment.',
        'Nodes online' => 'Nodes en ligne',
        'Not watched yet' => 'Pas encore surveillé',
        'Notice' => 'Avis',
        'Now' => 'Maintenant',
        'Offline' => 'Hors ligne',
        'Online' => 'En ligne',
        'Panel' => 'Panel',
        'Panel update' => 'Mise à jour du panel',
        'Planned maintenance' => 'Maintenance prévue',
        'Recent maintenances' => 'Maintenances récentes',
        'Refreshed every minute' => 'Actualisé chaque minute',
        'Resolved' => 'Résolu',
        'Servers' => 'Serveurs',
        'Shop' => 'Boutique',
        'Sign in' => 'Se connecter',
        'Some services are disrupted' => 'Certains services sont perturbés',
        'Some services may be unavailable for a few minutes.' => 'Certains services peuvent être indisponibles quelques minutes.',
        'Status' => 'Statut',
        'Status of the services.' => 'État des services.',
        'The team knows about it and is working on it.' => "L'équipe est au courant et s'en occupe.",
        'Updated' => 'Mis à jour à',
        'VPS' => 'VPS',
        'over 7 days' => 'sur 7 jours',
        'until' => "jusqu'à",
    ];

    /** @return Closure(string): string */
    public static function for(?string $userLanguage, ?string $browserLanguage): Closure
    {
        $language = $userLanguage ?: ($browserLanguage ?: (string) config('app.locale', 'en'));
        $french = str_starts_with(mb_strtolower($language), 'fr');

        return fn (string $text): string => $french ? (self::FR[$text] ?? $text) : ($text === 'html-lang' ? 'en' : $text);
    }
}
