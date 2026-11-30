# Publie : liste des destinations facon Booking (meilleurs prix, populaires, continents,
# drapeaux) et boutons Google / Facebook / Instagram affiches seulement s'ils sont configures.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-destinations-connexion.ps1

$fichiers = @(
  'backend-mokili/app/Http/Controllers/Voyage/FlightController.php',
  'backend-mokili/config/continents.php',
  'backend-mokili/resources/js/Components/AirportInput.vue',
  'backend-mokili/resources/js/Components/FlightSearchForm.vue',
  'backend-mokili/app/Services/Auth/SocialOAuthService.php',
  'backend-mokili/app/Http/Middleware/HandleInertiaRequests.php',
  'backend-mokili/resources/js/Pages/Auth/Login.vue',
  'backend-mokili/resources/js/Pages/Auth/Register.vue',
  'publier-destinations-connexion.ps1'
)

Write-Host "Fichiers modifies :" -ForegroundColor Cyan
git status --short -- $fichiers
git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }

git commit -m "Vols : liste des destinations sans bandeau depuis la ville de depart"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }

git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
  Write-Host "VS Code : icone Comptes (en bas a gauche) > Se connecter avec GitHub, puis relancez ce script." -ForegroundColor Yellow
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
