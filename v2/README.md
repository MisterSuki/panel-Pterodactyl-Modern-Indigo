# Modern Indigo pour Pterodactyl 2.0

Ce dossier prépare le thème pour **Pterodactyl 2.0**. Il ne sert pas à la version 1.x : le reste du dépôt et
`install.sh` restent la version à installer sur un panel 1.15.x.

Pterodactyl 2.0 ne se modifie plus en remplaçant ses fichiers. Les thèmes et les ajouts sont des **extensions**
(un `extension.json`, du React avec le SDK `@pterodactyl/sdk`, et une partie PHP si besoin). Tout est donc réécrit,
étape par étape.

## Où on en est

| Étape | Contenu | État |
| --- | --- | --- |
| 1. Le look | Couleurs d'accent, fond (dégradés, effets animés, image), verre, barre latérale, logo | **Écrit, pas encore compilé ni essayé sur un panel 2.0** |
| 2. Boutique + paiements | Offres, générateur, Stripe / SumUp, page d'accueil | À faire |
| 3. Discord + support | Connexion Discord, bot, tickets, notifications | À faire |
| 4. Hébergement web + VPS | Sites web, sous-domaines, Mini VPS, phpMyAdmin, mails | À faire |
| 5. Assistant IA + Claude | Assistant Groq, connecteur Claude (MCP) | À faire |

Les tables de la 1.x (boutique, tickets, sites…) devront être reprises par les migrations de chaque extension
avant de passer un vrai panel en 2.0.

## Le thème : `modern-indigo/`

Ce que l'administrateur règle sur **Admin > Themes** (comme la page Apparence de la 1.x) :

- la couleur d'accent : bleu, indigo, violet, rose, rouge, orange, vert, turquoise, graphite ;
- le fond : un dégradé (Liquid, Midnight, Ocean, Sunset, Forest), un effet animé (Aurora, Silk, Plasma, Waves, Lines,
  Glow, Beams, Stars, Bubbles) ou une image, avec l'assombrissement et le flou ;
- le logo, affiché dans la barre latérale et sur la page de connexion.

Les effets animés sont les mêmes shaders WebGL que la 1.x. Ils restent immobiles pour les personnes qui ont demandé
moins d'animations à leur appareil.

## L'essayer sur un panel 2.0 de test

Sur la machine du panel 2.0 (jamais sur le panel en production) :

```bash
cd /var/www/pterodactyl
cp -r /chemin/vers/ce/depot/v2/modern-indigo extensions/modern-indigo
cd extensions/modern-indigo
npm install
npm run build
npm test
php ../../artisan p:extension:install . --enable
php ../../artisan p:theme:activate modern-indigo
```

Pour l'essayer sans l'imposer à tout le monde, ne lance pas la dernière commande : choisis **Preview for me** sur
**Admin > Themes**. En cas de souci, `?safe_mode=1` à la fin d'une adresse du panel affiche le thème d'origine, et
`php artisan p:theme:reset` le remet pour tout le monde.
