# Publie : resultats de vols facon Skyscanner (logos des compagnies, prix en FCFA,
# noms des villes, bandeau des dates, filtres epures) + « Demander ce billet a MOKILI »
# quand une recherche ne donne rien.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-vols-sans-resultat.ps1

$fichiers = @(
  'backend-mokili/resources/js/Pages/Voyage/Vols/Results.vue',
  'backend-mokili/resources/js/Components/FlightOfferCard.vue',
  'backend-mokili/resources/js/Components/AirlineLogo.vue',
  'backend-mokili/resources/js/utils/flights.js',
  'publier-vols-sans-resultat.ps1'
)

git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }
git commit -m "Vols : resultats facon Skyscanner (logos, FCFA, villes, dates proches) et demande de billet a MOKILI"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }
git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
