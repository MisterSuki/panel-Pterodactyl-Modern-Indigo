# Modern Indigo pour Pterodactyl 2.0

Ce dossier contient le thème pour **Pterodactyl 2.0**. Le reste du dépôt est la version pour un panel 1.x. Le
script `install.sh` sait passer un panel 1.x en 2.0 avec le thème et tous ses modules : voir
[Passer un panel 1.x en 2.0](#passer-un-panel-1x-en-20).

Pterodactyl 2.0 ne se modifie plus en remplaçant ses fichiers. Les thèmes et les ajouts sont des **extensions**
(un `extension.json`, du React avec le SDK `@pterodactyl/sdk`, et une partie PHP si besoin). Tout est donc réécrit,
étape par étape.

## Où on en est

| Étape | Contenu | État |
| --- | --- | --- |
| 1. Le look | Couleurs d'accent, fond (dégradés, effets animés, image), verre, barre latérale, logo | **Compilé avec le SDK 2.0.0. Le `p:extension:doctor` officiel passe. Toutes les vues du panel (226 rendus) s'affichent avec le thème sans casser une extension. Pas encore vu dans un navigateur sur un vrai panel 2.0** |
| 2. Boutique + paiements | Offres, générateur, crédit, Stripe / PayPal / SumUp, ressources au mois, serveurs sur mesure | **Extension `mi-shop` compilée, `p:extension:doctor` OK, 60 vérifications des services passées (achat, paiement, renouvellement, expiration, factures, sur mesure). Pas encore vue sur un vrai panel 2.0** |
| 3. Discord + support | Connexion Discord, bot, tickets, notifications, partage d'écran avec le support | **Extension `mi-support` compilée, `p:extension:doctor` OK, 58 vérifications passées (tickets, notes internes, transcriptions, bot, signature Discord, reprise de la 1.x), plus 23 pour le partage d'écran (« Voir l'écran » sur la fiche d'un utilisateur et sur un ticket ; la personne accepte et choisit quoi partager, rien n'est enregistré). Pas encore vue sur un vrai panel 2.0** |
| 4. Hébergement web + VPS | Sites web, sous-domaines, Mini VPS, phpMyAdmin, mails | **Sites, domaines et mails : extension `mi-web` compilée, `p:extension:doctor` OK, 67 vérifications passées (sous-domaines chez Cloudflare, domaines perso, HTTPS par l'agent du nœud, type de site, surveillance, boîtes mail, reprise de la 1.x). Pas encore vue sur un vrai panel 2.0. VPS Proxmox et Mini VPS : extension `mi-vps` compilée, `p:extension:doctor` OK, 43 vérifications passées (création étape par étape, échec et relance, suppression, adresses IP, droits des sous-utilisateurs, reprise de la 1.x). phpMyAdmin : à faire** |
| 5. Assistant IA + Claude | Assistant Groq, connecteur Claude (MCP) | **Extension `mi-assistant` compilée, `p:extension:doctor` OK, 75 vérifications passées (secrets masqués, console lue par le panel, changements de fichiers préparés, appliqués et remis, Groq et ses limites, connecteur Claude et ses droits, reprise de la 1.x). Pas encore vue sur un vrai panel 2.0** |
| 6. Langue française | Tout le panel en français comme sur la 1.x, choix Français / English | **Extension `mi-lang` : le traducteur de la 1.x avec son dictionnaire, complété des textes de la 2.0 (4 100 textes). Choix de la langue sur la page du compte et sous la connexion. Les fichiers FR de la 1.x sont copiés dans `resources/lang/fr` pour que « Français » soit proposé par le panel** |
| 7. Vue d'ensemble de l'admin | Serveurs en direct (état, CPU, mémoire, démarrer / arrêter / suspendre plusieurs serveurs à la fois), mise à jour du thème et du panel en un bouton, chiffres, capacité des nodes, derniers serveurs et utilisateurs | **Extension `mi-admin` : le bouton « Mettre à jour maintenant » de la 1.x (même service systemd, qui met aussi Pterodactyl à jour), l'état de chaque extension du thème avec son erreur, 18 vérifications passées** |
| 8. Notifications et statut | Cloche, alertes des serveurs (crash, démarrage, arrêt, mémoire, disque, site) dans la cloche, sur Discord et en message privé du bot, notifications sur téléphone, annonces, maintenances, page de statut publique | **Extension `mi-notify` : tout repris de la 1.x, avec ses notifications, ses alertes et les clés des téléphones déjà abonnés ; les réponses aux tickets, la fin d'un serveur de la boutique et les sites hors ligne sonnent aussi dans la cloche ; 30 vérifications passées** |
| 9. Mes fichiers | Fichiers des utilisateurs gardés sur le panel, dossiers, liens de partage, dossiers partagés, conversion avec ffmpeg, espace de chaque utilisateur dans l'admin | **Extension `mi-files` : tout repris de la 1.x, avec les fichiers déjà envoyés, leurs liens `/f/…` et `/d/…` et l'espace donné à chacun ; 39 vérifications passées, plus les liens publics à travers le vrai noyau HTTP**
| 10. Compte | Passkeys (Face ID, Touch ID, Windows Hello, clé de sécurité), inscription, « Se connecter en tant que cet utilisateur » pour l'admin, « Actifs en ce moment », photo de profil, apparence de chacun (couleur, fond, effet, animations) | **Extension `mi-account` : passkeys de la 1.x gardées, interrupteur d'inscription repris, photo de profil de la 2.0 activée comme sur la 1.x, carte « Mon apparence » sur la page du compte (choix de la 1.x repris), 27 vérifications passées (vraie signature WebAuthn, compteur, autre site, autre clé, inscription, connexion en tant que, présence). Rôles du staff (Admin > Staff, rôles de la 1.x repris) : les tickets et la boutique sur une page « Staff » ; la 2.0 garde le reste de l'admin (serveurs, utilisateurs, nodes, paramètres) pour les administrateurs principaux**
| 11. Jeux | Joueurs en ligne (Steam, Minecraft Java et Bedrock, FiveM) sur la console et les cartes, bouton txAdmin, page « Statistiques » (joueurs et ressources sur 24 h, 7 jours, 30 jours), sauvegardes automatiques | **Extension `mi-game` : historique et plans de sauvegarde de la 1.x gardés, 28 vérifications passées (relevés toutes les 5 minutes, statistiques, droits des sous-utilisateurs, sauvegardes : limite, celles faites à la main jamais supprimées, nœud injoignable, serveur suspendu)**
| 12. phpMyAdmin | Bouton « Ouvrir dans phpMyAdmin » sur la page Bases de données (déjà connecté), état et commande d'installation dans Admin > Hôtes de bases de données | **Extension `mi-pma` : le phpMyAdmin installé par la 1.x marche à nouveau sans rien changer (même adresse `/api/phpmyadmin/redeem` et même `.env`). La mise à jour repasse phpMyAdmin sur le PHP de la 2.0 si l'ancien n'est plus là. 14 vérifications passées (lien à usage unique, secret, droits, base d'un autre serveur refusée)**
| 13. Page d'accueil et appli | La page que voient les visiteurs avant de se connecter (textes, fonctions, offres de la boutique, questions fréquentes, nombre de serveurs), modifiable dans Admin > Page d'accueil ; le panel installable comme une appli (manifest) | **Extension `mi-landing` : reprend la page d'accueil de la 1.x telle quelle, dans la couleur et avec le logo du thème ; aussi visible à `/welcome`. 20 vérifications passées (visiteur, connecté, désactivée, offres, textes nettoyés, manifest)**
| 14. Installations | Installer Wings sur la machine d'un node, créer un hôte de bases de données (MariaDB), depuis l'admin, par SSH (mot de passe utilisé une fois, ou clé du panel) avec le journal en direct | **Extension `mi-install` : onglet « Installer Wings » sur chaque node, carte « Créer un hôte automatiquement » dans Admin > Hôtes de bases de données. Garde la clé SSH du panel de la 1.x. 14 vérifications passées (lancement en arrière-plan, demande chiffrée, mot de passe jamais dans le journal, échec expliqué)**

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

## Le support et Discord : `mi-support/`

Les tickets et Discord de la 1.x, en extension :

- **Compte > Support** : ouvrir un ticket (lié ou non à un serveur), suivre la conversation (les réponses arrivent
  sans recharger), fermer, rouvrir, télécharger la transcription. Le lien du menu affiche le nombre de réponses non
  lues ;
- dans l'administration, un groupe **Support** : tous les tickets (en attente d'abord, puis par priorité), la réponse
  ou la note interne invisible pour le client, la priorité, la personne qui s'en occupe, le statut ; et la page
  **Bot Discord** avec les adresses à donner à Discord, la déclaration des commandes et un message de test ;
- **se connecter avec Discord** sur la page de connexion, et lier ou délier Discord depuis la page Compte. Un compte
  avec la double authentification doit toujours donner son code. Un compte administrateur n'est jamais ouvert par une
  simple adresse e-mail identique : il lie Discord depuis sa page Compte ;
- le **bot** : `/servers`, `/status`, `/start`, `/restart`, `/stop` avec les boutons, en français ou en anglais selon
  Discord, avec les droits de la personne sur chaque serveur. Il prévient en message privé quand le staff répond à
  un ticket.

En passant d'un panel 1.x à 2.0, les tickets, les comptes Discord liés et les réglages (clés OAuth2 et du bot) sont
repris. Les adresses de la 1.x restent valables : rien à changer chez Discord (discord.com/developers) :

- la redirection OAuth2 reste `https://ton-panel/auth/discord/callback` ;
- l'Interactions Endpoint URL reste `https://ton-panel/api/discord/interactions` (`https://ton-panel/discord/interactions` marche aussi).

Les clés se règlent dans **Extensions > Support et Discord (Modern Indigo)**. Le partage d'écran et la bulle de
support flottante de la 1.x ne sont pas repris pour l'instant.

## Les sites web, les domaines et les mails : `mi-web/`

L'hébergement web de la 1.x, en extension :

- sur chaque serveur, une page **Domaines** : des sous-domaines sous les domaines du panel, créés tout de suite chez
  le fournisseur DNS (Cloudflare, Bunny.net, PowerDNS), avec les enregistrements SRV si l'administration en veut, et
  les domaines personnels avec les enregistrements à créer et le bouton « Vérifier ». La page n'apparaît que si le
  panel a un domaine à proposer ou accepte les domaines personnels ;
- sur un site (egg avec la fonction `web`), une page **Site web** : son domaine (le sien ou un sous-domaine offert),
  www détecté tout seul, le certificat HTTPS, le type de site (PHP, Node.js, Python, Emby) et sa version, WordPress,
  Joomla, PrestaShop, Nextcloud, Dolibarr, ClientXCMS, WHMCS ou Drupal en un clic, et la surveillance (visite toutes
  les 5 minutes, disponibilité sur 24 h et 7 jours, e-mail au propriétaire quand le site ne répond plus puis quand il
  répond de nouveau, et avant la fin du certificat) ;
- une page **E-mails** : des adresses sur le domaine du site, les enregistrements MX, SPF, DKIM et DMARC avec leur
  vérification, l'espace utilisé, le changement de mot de passe et le lien du webmail ;
- dans l'administration, un groupe **Hébergement** : les domaines du panel et leurs clés (jamais renvoyées au
  navigateur), les règles des sous-domaines et la limite d'un serveur ; les eggs des sites (installés ou mis à jour
  en un clic), l'agent web de chaque nœud, tous les domaines et leur certificat, la création d'un site pour un
  client ; le serveur de mails, ses limites et la clé de son agent.

En passant d'un panel 1.x à 2.0, les domaines, sous-domaines, domaines perso, sites, boîtes mail et réglages sont
repris tels quels. Les agents se mettent à jour avec le script d'installation du thème : l'agent web (`v2`) et
l'agent mail (`v2`) parlent aux deux versions du panel, ils essaient l'autre adresse quand la première répond 404.
Les eggs des sites s'installent depuis **Admin > Sites web**. phpMyAdmin vient ensuite.

## Les VPS Proxmox et les Mini VPS : `mi-vps/`

Les VPS de la 1.x, en extension :

- **Compte > VPS** (le lien n'apparaît que pour quelqu'un qui a un VPS ou un Mini VPS) : ses VPS avec leur état, et
  pour chacun l'alimentation (démarrer, redémarrer, éteindre, forcer l'arrêt), le processeur, la mémoire, le disque,
  les adresses IP, le mot de passe root du premier démarrage, l'historique (heure, jour, semaine), la console dans la
  page ou en grand (taper un texte selon le clavier AZERTY ou QWERTY de la machine, Ctrl+Alt+Del, zoom, plein écran),
  et les sous-utilisateurs avec leurs droits (alimentation, console, mot de passe). Ses Mini VPS sont listés dessous ;
- dans l'administration, **Hébergement > Proxmox** : les hôtes et leur jeton d'API (le secret n'est jamais renvoyé au
  navigateur), leurs nœuds et leur stockage, les VPS des clients avec leur étape de création, la création d'un VPS
  depuis un modèle cloud-init (cœurs, mémoire, disque, adresse IP, clé SSH), le don d'une machine existante, la
  reprise ou la suppression d'un VPS, les adresses IP publiques (avec leur MAC virtuelle), et l'installation de l'egg
  Mini VPS.

En passant d'un panel 1.x à 2.0, les hôtes, VPS, adresses et sous-utilisateurs sont repris tels quels (les secrets
restent lisibles : la clé du panel ne change pas). La console passe toujours par le relais `pterodactyl-vnc-relay`
installé par le script du thème (option `--console`) et l'adresse `/vnc-relay/` de nginx : rien ne change pour lui.

## L'assistant IA et Claude : `mi-assistant/`

L'assistant et le connecteur Claude de la 1.x, en extension :

- sur chaque serveur, une page **Assistant IA** (pour ceux qui voient sa console) : on pose une question, l'assistant
  lit la console (maintenant lue par le panel lui-même, plus besoin d'avoir la console ouverte), les réglages de
  démarrage et les fichiers, explique le problème et prépare les corrections. Chaque changement de fichier s'affiche
  (lignes retirées et ajoutées) avec **Appliquer**, et peut être remis comme avant à tout moment. Les clés, mots de
  passe et jetons sont masqués avant l'envoi à l'IA, y compris dans la commande de démarrage ;
- **Compte > Claude** : des liens qui relient l'app Claude aux serveurs de la personne (connecteur MCP, avec ses
  droits) : lister les serveurs, lire la console, envoyer une commande, démarrer ou arrêter, lire et corriger les
  fichiers. Un lien en lecture seule ne peut rien changer. L'adresse n'est montrée qu'une fois, seul son empreinte
  est gardée ;
- dans l'administration, **Assistant IA** : l'état, le modèle, l'accès et un bouton pour tester la clé. Les réglages
  (activation, clé Groq gardée chiffrée, modèle, accès pour tous ou les administrateurs, questions par jour) sont
  dans **Extensions > Assistant IA et Claude (Modern Indigo)**.

En passant d'un panel 1.x à 2.0, les réglages (et la clé Groq, ou `GROQ_API_KEY` du `.env`), l'historique des
changements de fichiers et les liens Claude sont repris : les liens déjà ajoutés dans Claude continuent de marcher,
leur adresse `https://ton-panel/mcp/…` ne change pas.

## Passer un panel 1.x en 2.0

Pterodactyl refuse de passer d'une version majeure à l'autre avec sa commande de mise à jour. Le script du thème suit
le guide officiel (docs.pterodactyl.io, « Upgrading from 1.x ») et y ajoute le thème :

- depuis l'administration : **Passer à 2.x** sur la page d'accueil de l'admin (administrateurs principaux), quand le
  service de mise à jour du thème est installé ;
- ou en SSH, en root :

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/MisterSuki/panel-Pterodactyl-Modern-Indigo/main/install.sh) --to-v2
```

`--dry-run` montre ce qui serait fait sans rien changer, `--v2-release=2.0.0` choisit la version.

Ce qu'il fait, dans l'ordre :

1. il vérifie le panel (1.12 ou plus), le système (Ubuntu 22.04/24.04/26.04 ou Debian 12/13), nginx, MySQL ou MariaDB ;
2. il installe PHP 8.3 ou plus avec `intl` si besoin (à côté de l'ancien PHP) ;
3. il met le panel en maintenance, arrête la file d'attente, **sauvegarde la base** (`panel.sql`), le `.env` et les
   fichiers nginx dans `/var/backups/pterodactyl-theme/v2-<date>/` ;
4. il installe la 2.0 dans un **nouveau dossier** (`/var/www/pterodactyl-2.0`), avec le même `.env` (même clé), les
   fichiers de `storage/app`, et lance les migrations ;
5. il échange les dossiers : l'ancien panel reste dans `/var/www/pterodactyl-1.x` ;
6. il adapte nginx (le bloc `/assets/` de la 2.0, le PHP 8.3) et la file d'attente ;
7. il installe le thème et ses extensions (boutique, support, hébergement, VPS, assistant), active le thème et reprend
   les photos de profil.

Si une étape échoue, tout est remis comme avant : l'ancien dossier, la base, nginx, PHP, et le panel 1.x repart.

Wings n'a pas besoin d'être mis à jour tout de suite : Wings 1.x marche avec le panel 2.0.

Pas encore en 2.0 (leurs données restent dans la base, elles reviendront avec les mises à jour suivantes) : les rôles
du staff, les suspensions et les plans de sauvegarde, les notifications et la page de statut, Mes fichiers, les clés
d'accès (passkeys) et les notifications push, phpMyAdmin ouvert depuis le panel (phpMyAdmin lui-même reste installé).

Après le passage, les mises à jour se font comme avant (bouton de l'admin ou `install.sh --update`) : le script voit
que le panel est en 2.0, le met à jour avec `p:upgrade` s'il y a une nouvelle 2.x, puis met à jour les extensions.

À faire après le passage : changer les adresses des webhooks Stripe et SumUp, et celles de Discord (voir plus haut).

## Back to 1.x

Si la 2.0 ne convient pas, le panel 1.x est resté dans `/var/www/pterodactyl-1.x`, et la base, le `.env` et les
fichiers nginx d'avant dans `/var/backups/pterodactyl-theme/v2-<date>/`. En root (remplace `<date>`, et `8.x` par la
version de PHP de la 1.x) :

```bash
B=/var/backups/pterodactyl-theme/v2-<date>
cd /var/www
php pterodactyl/artisan down
systemctl stop pteroq
mv pterodactyl pterodactyl-2.0.old
mv pterodactyl-1.x pterodactyl
# La base d'avant le passage (ce qui a été fait en 2.0 depuis est perdu).
DB=$(grep '^DB_DATABASE=' pterodactyl/.env | cut -d= -f2)
mysql "$DB" < "$B/panel.sql"
# Les fichiers nginx d'avant (nginx-files.txt dit où remettre chacun).
while read -r saved original; do cp -p "$B/$saved" "$original"; done < "$B/nginx-files.txt"
nginx -t && systemctl reload nginx
sed -i -E 's#/usr/bin/php[0-9.]+#/usr/bin/php8.x#' /etc/systemd/system/pteroq.service && systemctl daemon-reload
cd pterodactyl && php8.x artisan optimize:clear
chown -R www-data:www-data /var/www/pterodactyl
systemctl restart php8.x-fpm
systemctl start pteroq
php8.x artisan up
```

Les tables ajoutées par la 2.0 restent dans la base après l'import : elles ne gênent pas la 1.x. Si le passage a
échoué en cours de route, le script a déjà fait tout ça tout seul.

## L'essayer sur un panel 2.0 de test

Le thème est déjà compilé (`modern-indigo/dist/`) : il n'y a rien à construire. Sur la machine d'un panel 2.0 de
test (jamais sur le panel en production) :

```bash
cd /var/www/pterodactyl
git clone --depth 1 https://github.com/MisterSuki/panel-Pterodactyl-Modern-Indigo.git /tmp/modern-indigo
php artisan p:extension:install /tmp/modern-indigo/v2/modern-indigo --enable
php artisan p:theme:activate modern-indigo
php artisan p:extension:install /tmp/modern-indigo/v2/mi-shop --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-support --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-web --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-vps --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-assistant --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-lang --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-admin --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-notify --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-files --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-account --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-game --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-pma --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-landing --enable
php artisan p:extension:install /tmp/modern-indigo/v2/mi-install --enable
cp -R /tmp/modern-indigo/resources/lang/fr resources/lang/
```

Pour essayer le thème sans l'imposer à tout le monde, ne lance pas `p:theme:activate` : choisis **Preview for me** sur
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
