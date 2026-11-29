# Ouvre l'ecran de jeu (la tele) dans Edge/Chrome AVEC le son automatique autorise :
# la voix de la video des regles se lance toute seule, sans aucun clic.
#   ./tele.ps1                 ouvre http://localhost:8000 en plein ecran
#   ./tele.ps1 -Chrome         force Google Chrome (Edge sinon par defaut)
#   ./tele.ps1 -Port 8000 -Fenetre
# (Profil de navigateur dedie dans var/tv-profile : n'affecte pas votre navigation habituelle.)
param([int]$Port = 8000, [switch]$Fenetre, [switch]$Chrome)

$chrome = @(
    "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
    "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe"
)
$candidats = @(
    "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
    "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
    "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
    "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe"
)
if ($Chrome) { $candidats = $chrome }
$navigateur = $candidats | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $navigateur) {
    Write-Host "Edge ou Chrome introuvable." -ForegroundColor Red
    exit 1
}

$profil = Join-Path $PSScriptRoot 'var\tv-profile'
$arguments = @(
    "--user-data-dir=$profil",
    '--autoplay-policy=no-user-gesture-required',
    '--no-first-run',
    '--no-default-browser-check',
    "http://localhost:$Port"
)
if (-not $Fenetre) { $arguments += '--start-fullscreen' }

Start-Process -FilePath $navigateur -ArgumentList $arguments
