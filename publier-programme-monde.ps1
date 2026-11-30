# Publie : programme des vols pour tous les aeroports du monde (recherche mondiale,
# raccourcis par continent) + la liste des destinations sans bandeau.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-programme-monde.ps1

$fichiers = @(
  'backend-mokili/app/Http/Controllers/Voyage/FlightController.php',
  'backend-mokili/resources/js/Pages/Voyage/Vols/Horaires.vue',
  'backend-mokili/resources/js/Components/AirportInput.vue',
  'backend-mokili/resources/js/Components/FlightSearchForm.vue',
  'publier-programme-monde.ps1'
)

Write-Host "Fichiers modifies :" -ForegroundColor Cyan
git status --short -- $fichiers
git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }

git commit -m "Vols : programme des vols pour tous les aeroports du monde (recherche, raccourcis par continent)"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }

git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
  Write-Host "VS Code : icone Comptes (en bas a gauche) > Se connecter avec GitHub, puis relancez ce script." -ForegroundColor Yellow
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
