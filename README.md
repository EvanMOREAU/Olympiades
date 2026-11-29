# Les Olympiades des 104 ans

Application Symfony 8.1 pour animer la soirée : un ordinateur branché sur la télé héberge la partie,
les invités la rejoignent avec leur téléphone (QR code ou code à 5 caractères).

## Lancer

```powershell
./start.ps1          # port 8000 par défaut, ./start.ps1 -Port 8080 pour changer
```

- Écran de jeu (la télé) : `http://localhost:8000` → « Créer une partie »
- Téléphones : le QR code affiché utilise automatiquement l'IP du réseau local
  (forcer une URL avec `APP_PUBLIC_URL=http://…` dans `.env.local`).
- Le script utilise `.php/php.ini` (copie du php.ini système + extensions `zip` et `pdo_sqlite`)
  pour ne pas modifier ta config PHP. Pour t'en passer, active ces deux extensions dans ton `php.ini`.
- Le pare-feu Windows doit autoriser les connexions entrantes sur le port choisi.

## Déroulé d'une partie

1. **Inscriptions** : les joueurs scannent le QR code et choisissent un pseudo (max 20).
2. **Former les équipes** : 2 équipes (rouge / bleue) sont pré-créées et remplies au hasard.
   L'admin glisse-dépose (ou clique les pastilles) pour rééquilibrer, désigne 1 à 2 arbitres, règle le programme des épreuves.
3. **Vote des noms d'équipe** : chaque joueur vote (2 voix) ; les noms attribués sont toujours distincts.
4. **Olympiades** : 16 épreuves (catalogue dans `config/minigames.php`), jugées par les arbitres depuis leur téléphone, classement en direct.

Si la session de l'admin est perdue : `/partie/CODE/ecran?cle=<adminToken>` (jeton en base, table `game`).

## Technique

- Doctrine ORM + SQLite (`var/data_dev.db`), migrations dans `migrations/`
- Twig + AssetMapper + Stimulus + Turbo (aucun build Node)
- Rafraîchissement des écrans par polling léger (fragments HTML toutes les 2,5–3 s)
- Thème : `assets/styles/app.css` ; logique métier : `src/Service/GameManager.php`
- Catalogue des épreuves : données dans `config/minigames.php`, logique d'accès dans `src/Enum/MiniGame.php`
- Parties abandonnées : purgées après 3 min sans hôte (avant le départ) ou 6 h (partie démarrée)

## Mise à jour depuis GitHub (panel admin)

Page : `/admin/mise-a-jour`, protégée par mot de passe. Elle compare le site au dépôt
<https://github.com/EvanMOREAU/Olympiades.git> (branche `main`) et applique les nouveautés en un clic :
`git` (fast-forward uniquement), `composer install`, `importmap:install`, migrations, compilation des assets (prod), vidage du cache.
Le site passe en maintenance (503) pendant l'opération, et revient au code précédent en cas d'échec.

Mise en place sur le serveur :

1. Le site doit être un **clone git** du dépôt (`git clone https://github.com/EvanMOREAU/Olympiades.git`), avec `git` et `composer` disponibles
   (`COMPOSER_BIN` pour indiquer un chemin particulier) et les droits d'écriture pour l'utilisateur du serveur web.
2. Générer le mot de passe : `php bin/console app:update:password`, puis copier la ligne `UPDATE_ADMIN_PASSWORD_HASH='…'` dans `.env.local`.
   Sans cette variable, le panel reste inaccessible.
3. Optionnel : `UPDATE_REPOSITORY` et `UPDATE_BRANCH` pour changer la source.

Garde-fous : mot de passe + jeton CSRF + limite de tentatives, confirmation demandée si des parties sont en cours,
une seule mise à jour à la fois. Un fichier **suivi par git** modifié à la main sur le serveur bloque la mise à jour
(les fichiers non suivis comme `.env.local` ne gênent pas). En ligne de commande : `php bin/console app:update`.

## Tests

```powershell
$env:PHPRC = (Resolve-Path .php).Path; php bin/phpunit
```

Les tests utilisent une base SQLite en mémoire (`.env.test`).
