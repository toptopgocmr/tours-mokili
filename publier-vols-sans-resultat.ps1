# Publie : quand une recherche de vol ne donne rien, bouton
# « Demander ce billet a MOKILI » (email pre-rempli).
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-vols-sans-resultat.ps1

$fichiers = @(
  'backend-mokili/resources/js/Pages/Voyage/Vols/Results.vue',
  'publier-vols-sans-resultat.ps1'
)

git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }
git commit -m "Vols : sans resultat, demande du billet a la billetterie MOKILI"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }
git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
