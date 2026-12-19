# Lighthouse strony menu: kilka przebiegów na telefon (mobile) i komputer (desktop), potem mediana.
# Uruchamiaj w folderze projektu (PowerShell na PC), gdy Pi nie jest obciążone:
#   .\loadtest\lighthouse.ps1 -Wersja v1
#   .\loadtest\lighthouse.ps1 -Wersja v8 -Pi 192.168.1.16
#   .\loadtest\lighthouse.ps1 -Wersja lokalnie -Url http://localhost:8080/food-hall/menus
# Wymaga Node.js (npx) i Chrome. Pełne raporty: loadtest/wyniki/lighthouse/ (poza repozytorium),
# podsumowanie: loadtest/wyniki/lighthouse-<wersja>.json (w repozytorium).
param(
    [Parameter(Mandatory)][string]$Wersja,
    [string]$Pi = '192.168.1.16',
    [string]$Url = '',
    [int]$Przebiegi = 3
)

if (-not $Url) { $Url = "http://${Pi}:8000/food-hall/menus" }
if (-not $env:CHROME_PATH) { $env:CHROME_PATH = 'C:\Program Files\Google\Chrome\Application\chrome.exe' }

$out = Join-Path $PSScriptRoot 'wyniki\lighthouse'
New-Item -ItemType Directory -Force $out | Out-Null

foreach ($profil in 'mobile', 'desktop') {
    $preset = @(if ($profil -eq 'desktop') { '--preset=desktop' })
    foreach ($n in 1..$Przebiegi) {
        $path = Join-Path $out "lighthouse-$Wersja-$profil-$n"
        Write-Host "Lighthouse $profil $n/$Przebiegi -> $path"
        npx -y lighthouse@13.9.1 $Url @preset --output=json --output=html "--output-path=$path" --chrome-flags='--headless=new' --quiet
        if ($LASTEXITCODE -ne 0) { throw "Lighthouse zakończył się błędem ($profil, przebieg $n)" }
    }
}

python (Join-Path $PSScriptRoot 'lighthouse_podsumowanie.py') $Wersja
