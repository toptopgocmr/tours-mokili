# Publie : « Reserver sans payer » avec delai selon la date du depart
# (48 h max ; vol : 24 h avant le depart ; trajet : 3 h avant), annulation
# automatique si non paye a temps, compte a rebours dans « Mes reservations ».
# Lancer depuis D:\MOKILI-TOURS\backend-mokili :
#   powershell -ExecutionPolicy Bypass -File .\publier-payer-plus-tard.ps1

$fichiers = @(
  'backend-mokili/app/Services/Bookings/PayLater.php',
  'backend-mokili/app/Http/Controllers/Voyage/FlightController.php',
  'backend-mokili/app/Http/Controllers/Voyage/BookingController.php',
  'backend-mokili/app/Http/Controllers/ReservationController.php',
  'backend-mokili/app/Services/Payments/PaymentService.php',
  'backend-mokili/resources/js/utils/payLater.js',
  'backend-mokili/resources/js/Pages/Voyage/Vols/Book.vue',
  'backend-mokili/resources/js/Pages/Voyage/Show.vue',
  'backend-mokili/resources/js/Pages/Reservations/Index.vue',
  'publier-payer-plus-tard.ps1'
)

git add -A -- $fichiers
if ($LASTEXITCODE -ne 0) { Write-Host "git add a echoue" -ForegroundColor Red; exit 1 }
git commit -m "Reservations : payer plus tard sous 48 h selon la date du depart, annulation si non paye a temps"
if ($LASTEXITCODE -ne 0) { Write-Host "Rien a publier (deja envoye ?)" -ForegroundColor Yellow }
git push origin main
if ($LASTEXITCODE -ne 0) {
  Write-Host "`nLe push a echoue (identification GitHub)." -ForegroundColor Red
} else {
  Write-Host "`nPublie. Railway redeploie automatiquement." -ForegroundColor Green
}
