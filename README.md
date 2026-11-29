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

## Tests

```powershell
$env:PHPRC = (Resolve-Path .php).Path; php bin/phpunit
```

Les tests utilisent une base SQLite en mémoire (`.env.test`).
