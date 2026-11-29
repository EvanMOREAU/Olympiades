# Lance le serveur des Olympiades (accessible depuis le reseau local).
#   ./start.ps1          mode "soiree" : rapide (cache compile, assets pre-compiles, OPcache)
#   ./start.ps1 -Dev     mode developpement : barre de debug, rechargement des assets a la volee (plus lent)
param([int]$Port = 8000, [switch]$Dev)

Set-Location $PSScriptRoot
$env:PHPRC = Join-Path $PSScriptRoot '.php'

# php.ini local : zip + sqlite + OPcache pour le serveur integre (gain majeur de vitesse)
$ini = Join-Path $env:PHPRC 'php.ini'
if ((Test-Path $ini) -and -not (Select-String -Path $ini -Pattern 'opcache.enable_cli' -Quiet)) {
    Add-Content $ini "`r`nopcache.enable=1`r`nopcache.enable_cli=1`r`nopcache.memory_consumption=128`r`nopcache.validate_timestamps=1`r`nopcache.revalidate_freq=2`r`n"
}

if ($Dev) {
    $env:APP_ENV = 'dev'
} else {
    $env:APP_ENV = 'prod'
    $env:APP_DEBUG = '0'
    Write-Host "  Preparation (cache + assets)..." -ForegroundColor DarkGray
    php bin/console cache:clear --no-warmup | Out-Null
    php bin/console asset-map:compile | Out-Null
    php bin/console cache:warmup | Out-Null
}

php bin/console doctrine:migrations:migrate --no-interaction | Out-Null

$ip = (Get-NetIPAddress -AddressFamily IPv4 |
    Where-Object { $_.IPAddress -notmatch '^(127|169\.254)\.' -and $_.PrefixOrigin -ne 'WellKnown' } |
    Select-Object -First 1).IPAddress

Write-Host ""
Write-Host "  Olympiades des 104 ans ($($env:APP_ENV))" -ForegroundColor Yellow
Write-Host "  Ecran de jeu (la tele)  : http://localhost:$Port"
Write-Host "  Pour les telephones     : http://${ip}:$Port"
Write-Host ""

# variables_order=EGPCS : sans le "E", le serveur ignore APP_ENV et reste en mode dev.
php -d variables_order=EGPCS -S "0.0.0.0:$Port" -t public
