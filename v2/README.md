# Modern Indigo pour Pterodactyl 2.0

Ce dossier prépare le thème pour **Pterodactyl 2.0**. Il ne sert pas à la version 1.x : le reste du dépôt et
`install.sh` restent la version à installer sur un panel 1.15.x.

Pterodactyl 2.0 ne se modifie plus en remplaçant ses fichiers. Les thèmes et les ajouts sont des **extensions**
(un `extension.json`, du React avec le SDK `@pterodactyl/sdk`, et une partie PHP si besoin). Tout est donc réécrit,
étape par étape.

## Où on en est

| Étape | Contenu | État |
| --- | --- | --- |
| 1. Le look | Couleurs d'accent, fond (dégradés, effets animés, image), verre, barre latérale, logo | **Compilé avec le SDK 2.0.0. Le `p:extension:doctor` officiel passe. Toutes les vues du panel (226 rendus) s'affichent avec le thème sans casser une extension. Pas encore vu dans un navigateur sur un vrai panel 2.0** |
| 2. Boutique + paiements | Offres, générateur, crédit, Stripe / PayPal / SumUp, ressources au mois, serveurs sur mesure | **Extension `mi-shop` compilée, `p:extension:doctor` OK, 60 vérifications des services passées (achat, paiement, renouvellement, expiration, factures, sur mesure). Pas encore vue sur un vrai panel 2.0** |
| 3. Discord + support | Connexion Discord, bot, tickets, notifications | À faire |
| 4. Hébergement web + VPS | Sites web, sous-domaines, Mini VPS, phpMyAdmin, mails | À faire |
| 5. Assistant IA + Claude | Assistant Groq, connecteur Claude (MCP) | À faire |

Les tables de la 1.x sont gardées : chaque extension reprend les siennes telles quelles au moment où elle est
activée (rien n'est recréé si la table existe déjà), avec ses réglages.

## Le thème : `modern-indigo/`

Ce que l'administrateur règle sur **Admin > Themes** (comme la page Apparence de la 1.x) :

- la couleur d'accent : bleu, indigo, violet, rose, rouge, orange, vert, turquoise, graphite ;
- le fond : un dégradé (Liquid, Midnight, Ocean, Sunset, Forest), un effet animé (Aurora, Silk, Plasma, Waves, Lines,
  Glow, Beams, Stars, Bubbles) ou une image, avec l'assombrissement et le flou ;
- le logo, affiché dans la barre latérale et sur la page de connexion.

Les effets animés sont les mêmes shaders WebGL que la 1.x. Ils restent immobiles pour les personnes qui ont demandé
moins d'animations à leur appareil.

## La boutique : `mi-shop/`

La boutique de la 1.x, en extension :

- **Compte > Boutique** : les offres par catégorie, les serveurs sur mesure, les commandes (renouveler, annuler), les
  factures du mois et le crédit (Stripe, PayPal ou SumUp, il ne manque que ce qui n'est pas couvert par le crédit) ;
- sur un serveur acheté, un onglet **Ressources** pour ajouter de la RAM, du disque, du CPU… facturés au mois ;
- sur le tableau de bord, la date de fin d'un serveur quand elle approche ;
- dans l'administration, un groupe **Boutique** : offres et catégories, générateur d'offres, commandes, crédit et
  paiements, prix des ressources et sur mesure. Les clés des paiements se règlent dans **Extensions > Boutique
  (Modern Indigo)**, où elles sont gardées chiffrées.

En passant d'un panel 1.x à 2.0, les offres, commandes, crédits, factures et réglages de la boutique sont repris.
Deux choses changent :

- les adresses des webhooks deviennent `https://ton-panel/shop/webhooks/stripe` et `…/shop/webhooks/sumup` : il faut
  les changer chez Stripe et SumUp (elles sont rappelées sur la page **Crédit et paiements**) ;
- les tâches planifiées s'appellent `mi-shop:expire` et `mi-shop:invoice` et tournent toutes seules avec le
  planificateur du panel.

Les tests des services se lancent contre un panel 2.0, sur une base SQLite en mémoire :
`php tests/services.php /var/www/pterodactyl`.

## L'essayer sur un panel 2.0 de test

Le thème est déjà compilé (`modern-indigo/dist/`) : il n'y a rien à construire. Sur la machine d'un panel 2.0 de
test (jamais sur le panel en production) :

```bash
cd /var/www/pterodactyl
git clone --depth 1 https://github.com/MisterSuki/panel-Pterodactyl-Modern-Indigo.git /tmp/modern-indigo
php artisan p:extension:install /tmp/modern-indigo/v2/modern-indigo --enable
php artisan p:theme:activate modern-indigo
php artisan p:extension:install /tmp/modern-indigo/v2/mi-shop --enable
```

Pour l'essayer sans l'imposer à tout le monde, ne lance pas la dernière commande : choisis **Preview for me** sur
**Admin > Themes**. En cas de souci, `?safe_mode=1` à la fin d'une adresse du panel affiche le thème d'origine, et
`php artisan p:theme:reset` le remet pour tout le monde.

## Le recompiler après une modification

Depuis le dossier du panel 2.0, qui contient le SDK dans `packages/sdk` :

```bash
cp -r /tmp/modern-indigo/v2/modern-indigo extensions/modern-indigo
cd extensions/modern-indigo
npm install
npm run build
```

Les tests (`npm test`) demandent une copie de travail du panel 2.0 (pas l'archive publiée), où
`npm run sdk:testing` a été lancé.
