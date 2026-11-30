# Publie : vols interieurs Canadian Airways Congo et Brazza Airlines (tarifs indicatifs,
# migration lancee automatiquement par Railway) + resultats de vols au style Skyscanner.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-compagnies-skyscanner.ps1

$fichiers = @(
  'backend-mokili/database/migrations/2026_11_30_000002_seed_domestic_airlines_fares.php',
  'backend-mokili/resources/js/Pages/Voyage/Vols/Results.vue',
  'backend-mokili/resources/js/Components/FlightOfferCard.vue',
  'publier-compagnies-skyscanner.ps1'
)

git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }
git commit -m "Vols : Canadian Airways Congo et Brazza Airlines sur les lignes interieures ; resultats au style Skyscanner"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }
git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
