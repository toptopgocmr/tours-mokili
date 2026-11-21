# Publie Voiture > Taxi (taxis, VTC, chauffeurs prives) sur le site + API /api/voiture/taxis pour l'app.
# Le site en ligne (Railway) est construit depuis le sous-dossier backend-mokili/.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-taxi.ps1

$fichiers = @(
  'backend-mokili/config/catalogue.php',
  'backend-mokili/app/Models/Voiture/Vehicle.php',
  'backend-mokili/app/Services/Voiture/GarageSearch.php',
  'backend-mokili/app/Http/Controllers/Voiture/VehicleController.php',
  'backend-mokili/app/Http/Controllers/Api/VehicleController.php',
  'backend-mokili/routes/api.php',
  'backend-mokili/resources/js/Pages/Voiture/Index.vue',
  'backend-mokili/resources/js/Pages/Voiture/Show.vue',
  'backend-mokili/resources/js/Pages/Partners/Show.vue',
  'backend-mokili/tests/Feature/VoitureTaxiTest.php',
  'publier-taxi.ps1'
)

Write-Host "Fichiers modifies :" -ForegroundColor Cyan
git status --short -- $fichiers
git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }

git commit -m "Voiture : onglet Taxi (taxis, VTC, chauffeurs prives) sur le site et API mobile /api/voiture/taxis"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }

git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
  Write-Host "VS Code : icone Comptes (en bas a gauche) > Se connecter avec GitHub, puis relancez ce script." -ForegroundColor Yellow
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
