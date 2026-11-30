# Publie : tous les aeroports du monde (8 800, 236 pays), fil d'Ariane sur toutes les
# pages du site (tous les services), et carte des parcours (vols, trains, bus, canots, bateaux, taxis).
# Le site en ligne (Railway) est construit depuis le sous-dossier backend-mokili/.
# La migration 2026_11_30_000001 s'execute toute seule au deploiement Railway.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-carte-aeroports.ps1

$fichiers = @(
  'backend-mokili/database/data/world_airports.json',
  'backend-mokili/database/migrations/2026_11_30_000001_add_world_airports.php',
  'backend-mokili/app/Models/Flights/Airport.php',
  'backend-mokili/app/Http/Controllers/Voyage/FlightController.php',
  'backend-mokili/app/Http/Controllers/Voyage/NetworkMapController.php',
  'backend-mokili/app/Services/Voyage/CityLocator.php',
  'backend-mokili/routes/web.php',
  'backend-mokili/resources/js/Components/Breadcrumb.vue',
  'backend-mokili/resources/js/Components/TravelNetworkMap.vue',
  'backend-mokili/resources/js/Layouts/MainLayout.vue',
  'backend-mokili/resources/js/Pages/Voyage/Index.vue',
  'backend-mokili/resources/js/Pages/Divertissement/Index.vue',
  'backend-mokili/resources/js/Pages/Divertissement/Show.vue',
  'backend-mokili/resources/js/Pages/Logement/Show.vue',
  'backend-mokili/resources/js/Pages/Partners/Show.vue',
  'backend-mokili/resources/js/Pages/Tourisme/Monde.vue',
  'backend-mokili/resources/js/Pages/Tourisme/Pays.vue',
  'backend-mokili/resources/js/Pages/Voiture/Show.vue',
  'backend-mokili/resources/js/Pages/Logement/Show.vue',
  'backend-mokili/resources/js/Pages/Voiture/Show.vue',
  'backend-mokili/resources/js/Pages/Divertissement/Index.vue',
  'backend-mokili/resources/js/Pages/Divertissement/Show.vue',
  'backend-mokili/resources/js/Pages/Partners/Show.vue',
  'backend-mokili/resources/js/Pages/Tourisme/Monde.vue',
  'backend-mokili/resources/js/Pages/Tourisme/Pays.vue',
  'publier-carte-aeroports.ps1'
)

Write-Host "Fichiers modifies :" -ForegroundColor Cyan
git status --short -- $fichiers
git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }

git commit -m "Voyage : aeroports du monde entier, fil d'Ariane sur tous les services, carte des parcours par pays (vols, trains, bus, canots, taxis)"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }

git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
  Write-Host "VS Code : icone Comptes (en bas a gauche) > Se connecter avec GitHub, puis relancez ce script." -ForegroundColor Yellow
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
