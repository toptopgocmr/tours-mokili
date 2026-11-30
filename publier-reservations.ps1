# Publie : destinations proposees dans le champ « Vers » des vols, carte retiree
# de l'onglet Vols, et « Reserver maintenant, payer plus tard » (vols et trajets)
# avec la page « Mes reservations » pour payer ensuite.
# Le site en ligne (Railway) est construit depuis le sous-dossier backend-mokili/.
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-reservations.ps1

$fichiers = @(
  'backend-mokili/app/Http/Controllers/Voyage/FlightController.php',
  'backend-mokili/app/Http/Controllers/Voyage/BookingController.php',
  'backend-mokili/app/Http/Controllers/CheckoutController.php',
  'backend-mokili/app/Http/Controllers/ReservationController.php',
  'backend-mokili/routes/web.php',
  'backend-mokili/resources/js/Components/AirportInput.vue',
  'backend-mokili/resources/js/Components/FlightSearchForm.vue',
  'backend-mokili/resources/js/Components/Breadcrumb.vue',
  'backend-mokili/resources/js/Layouts/MainLayout.vue',
  'backend-mokili/resources/js/Pages/Voyage/Index.vue',
  'backend-mokili/resources/js/Pages/Voyage/Show.vue',
  'backend-mokili/resources/js/Pages/Voyage/Vols/Book.vue',
  'backend-mokili/resources/js/Pages/Reservations/Index.vue',
  'publier-reservations.ps1'
)

Write-Host "Fichiers modifies :" -ForegroundColor Cyan
git status --short -- $fichiers
git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }

git commit -m "Voyage : destinations dans le champ Vers, carte retiree des vols, reserver maintenant et payer plus tard (page Mes reservations)"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }

git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
  Write-Host "VS Code : icone Comptes (en bas a gauche) > Se connecter avec GitHub, puis relancez ce script." -ForegroundColor Yellow
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
