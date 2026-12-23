<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Services;

/**
 * The texts of the messages the panel writes by itself (alerts, tickets, shop), in the language of the person who gets
 * them. {name} and the other words in braces are replaced.
 */
class AlertTexts
{
    private const array TEXTS = [
        'crash' => [
            'en' => ['{name} stopped unexpectedly', 'It was not stopped from the panel. Look at its console to know why.'],
            'fr' => ['{name} s’est arrêté de façon inattendue', 'Il n’a pas été arrêté depuis le panel. Regardez sa console pour savoir pourquoi.'],
        ],
        'crash_restart' => [
            'en' => ['{name} crashed and was restarted', 'The server stopped by itself and was started again automatically.'],
            'fr' => ['{name} a planté et a redémarré', 'Le serveur s’est arrêté tout seul et a été relancé automatiquement.'],
        ],
        'start' => [
            'en' => ['{name} started', 'The server is running.'],
            'fr' => ['{name} a démarré', 'Le serveur est en marche.'],
        ],
        'stop' => [
            'en' => ['{name} was stopped', 'The server was stopped from the panel.'],
            'fr' => ['{name} a été arrêté', 'Le serveur a été arrêté depuis le panel.'],
        ],
        'power_start' => [
            'en' => ['{name} is starting', 'Started by {by} from the panel.'],
            'fr' => ['{name} démarre', 'Démarrage lancé par {by} depuis le panel.'],
        ],
        'power_restart' => [
            'en' => ['{name} is restarting', 'Restarted by {by} from the panel.'],
            'fr' => ['{name} redémarre', 'Redémarrage lancé par {by} depuis le panel.'],
        ],
        'power_stop' => [
            'en' => ['{name} is stopping', 'Stopped by {by} from the panel.'],
            'fr' => ['{name} s’arrête', 'Arrêt demandé par {by} depuis le panel.'],
        ],
        'power_kill' => [
            'en' => ['{name} was forcibly stopped', 'Killed by {by} from the panel.'],
            'fr' => ['{name} a été arrêté de force', 'Arrêt forcé par {by} depuis le panel.'],
        ],
        'power_start_auto' => [
            'en' => ['{name} is starting', 'Started by a schedule.'],
            'fr' => ['{name} démarre', 'Démarrage lancé par une tâche planifiée.'],
        ],
        'power_restart_auto' => [
            'en' => ['{name} is restarting', 'Restarted by a schedule.'],
            'fr' => ['{name} redémarre', 'Redémarrage lancé par une tâche planifiée.'],
        ],
        'power_stop_auto' => [
            'en' => ['{name} is stopping', 'Stopped by a schedule.'],
            'fr' => ['{name} s’arrête', 'Arrêt lancé par une tâche planifiée.'],
        ],
        'power_kill_auto' => [
            'en' => ['{name} was forcibly stopped', 'Killed by a schedule.'],
            'fr' => ['{name} a été arrêté de force', 'Arrêt forcé par une tâche planifiée.'],
        ],
        'memory' => [
            'en' => ['{name} is almost out of memory', '{used} of {limit} used.'],
            'fr' => ['{name} manque bientôt de mémoire', '{used} utilisés sur {limit}.'],
        ],
        'disk' => [
            'en' => ['{name} is almost out of disk space', '{used} of {limit} used.'],
            'fr' => ['{name} n’a bientôt plus d’espace disque', '{used} utilisés sur {limit}.'],
        ],
        'site_down' => [
            'en' => ['The website {name} is down', '{url} does not answer ({reason}). It is checked again every minute.'],
            'fr' => ['Le site {name} est hors ligne', '{url} ne répond pas ({reason}). Il est vérifié à nouveau chaque minute.'],
        ],
        'site_up' => [
            'en' => ['The website {name} is back', '{url} answers again, after {duration} down.'],
            'fr' => ['Le site {name} est de retour', '{url} répond à nouveau, après {duration} hors ligne.'],
        ],
        'ssl_expiring' => [
            'en' => ['The certificate of {name} expires soon', 'The HTTPS certificate of {url} ends on {date} ({days} days left). It is usually renewed alone: check the domain in the Website tab.'],
            'fr' => ['Le certificat de {name} expire bientôt', 'Le certificat HTTPS de {url} se termine le {date} (plus que {days} jours). Il est normalement renouvelé tout seul : vérifiez le domaine dans l’onglet Site web.'],
        ],
        'test' => [
            'en' => ['Test of the alerts of {name}', 'The alerts of this server reach this channel.'],
            'fr' => ['Test des alertes de {name}', 'Les alertes de ce serveur arrivent bien dans ce salon.'],
        ],
        'web_dns_missing' => [
            'en' => ['No DNS record exists for {name}.', 'Create the record shown here in the DNS of the domain, and check that it was saved.'],
            'fr' => ['Aucun enregistrement DNS n’existe pour {name}.', 'Créez l’enregistrement affiché ici dans le DNS du domaine, et vérifiez qu’il a bien été enregistré.'],
        ],
        'web_dns_elsewhere' => [
            'en' => ['{name} leads to {found}, not to {wanted}.', 'Correct the record. With Cloudflare, the cloud must be grey (DNS only).'],
            'fr' => ['{name} mène à {found}, et non à {wanted}.', 'Corrigez l’enregistrement. Avec Cloudflare, le nuage doit être gris (DNS only).'],
        ],
        'open' => [
            'en' => ['Open in the panel', ''],
            'fr' => ['Ouvrir dans le panel', ''],
        ],
        'open_admin' => [
            'en' => ['Open the administration', ''],
            'fr' => ['Ouvrir l’administration', ''],
        ],
        'theme_update' => [
            'en' => ['Version {version} of the panel is out', 'You have version {installed}. Update it in one click: Administration → Overview → Update now.'],
            'fr' => ['La version {version} du panel est sortie', 'Vous avez la version {installed}. Mettez-la à jour en un clic : Administration → Vue d’ensemble → Mettre à jour maintenant.'],
        ],
        'ticket_reply' => [
            'en' => ['New answer to your ticket', '#{id} {subject}'],
            'fr' => ['Nouvelle réponse à votre ticket', '#{id} {subject}'],
        ],
        'shop_expired' => [
            'en' => ['{name} was suspended: its time ran out', 'Renew it in the shop to get it back. Its files are kept.'],
            'fr' => ['{name} a été suspendu : sa durée est écoulée', 'Renouvelez-le dans la boutique pour le récupérer. Ses fichiers sont conservés.'],
        ],
    ];

    /**
     * @return array{0: string, 1: string}
     */
    public static function get(string $key, ?string $language, array $vars = []): array
    {
        $set = self::TEXTS[$key] ?? ['en' => [$key, '']];
        $pair = $set[$language] ?? $set['en'];
        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return [strtr($pair[0], $replace), strtr($pair[1], $replace)];
    }
}
