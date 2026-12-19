# Uruchamia jeden test k6 (w Dockerze) i zapisuje wyniki jako loadtest/wyniki/<test>-<wersja>.*
# Uruchamiaj w folderze projektu (PowerShell na PC):
#   .\loadtest\pomiar.ps1 -Test smoke -Wersja v2
#   .\loadtest\pomiar.ps1 -Test ramp -Wersja v2 -Pi 192.168.1.16
#   .\loadtest\pomiar.ps1 -Test lunch -Wersja v7 -K6Env 'PEAK=150'
param(
    [Parameter(Mandatory)][ValidateSet('smoke', 'ramp', 'lunch', 'soak')][string]$Test,
    [Parameter(Mandatory)][string]$Wersja,
    [string]$Pi = '192.168.1.16',
    [string[]]$K6Env = @()
)

$name = "$Test-$Wersja"
$extra = foreach ($pair in $K6Env) { '-e'; $pair }

docker run --rm -v "${PWD}/loadtest:/scripts" -p 5665:5665 `
    -e "BASE_URL=http://${Pi}:8000" -e "TEST=$Test" @extra `
    -e K6_WEB_DASHBOARD=true -e "K6_WEB_DASHBOARD_EXPORT=/scripts/wyniki/$name.html" `
    grafana/k6 run --summary-export "/scripts/wyniki/$name.json" `
    --out "csv=/scripts/wyniki/$name-k6.csv.gz" /scripts/foodhall.js
