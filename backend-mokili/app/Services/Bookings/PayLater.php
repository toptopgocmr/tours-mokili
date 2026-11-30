<?php

namespace App\Services\Bookings;

use App\Models\Booking;
use App\Models\Flights\FlightBooking;
use App\Services\Flights\FlightBookingService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * « Reserver maintenant, payer plus tard » : la reservation est gardee 48 h
 * au maximum, et moins si le depart est proche.
 *
 *  - Vol    : payer au plus tard 24 h avant le depart (le temps d'emettre le billet)
 *             et avant la date limite d'emission de la compagnie si elle est connue.
 *  - Trajet : payer au plus tard 3 h avant le depart (bus, train, canot, taxi).
 *
 * Si ce delai laisse moins de 2 h (vol) / 1 h (trajet), le paiement immediat est exige.
 * Une reservation non payee a temps passe en « expired » (dossier vol annule).
 */
class PayLater
{
    public const HOLD_HOURS = 48;

    protected const RULES = [
        'flight' => ['before_departure' => 24, 'min_hours' => 2],
        'ride' => ['before_departure' => 3, 'min_hours' => 1],
    ];

    /** Date limite de paiement, ou null si le depart est trop proche pour payer plus tard. */
    public static function deadline(string $kind, mixed $departure, mixed $ticketingDeadline = null): ?CarbonInterface
    {
        $rule = self::RULES[$kind] ?? self::RULES['ride'];
        $limit = now()->addHours(self::HOLD_HOURS);

        if ($departure) {
            $limit = $limit->min(Carbon::parse($departure)->subHours($rule['before_departure']));
        }
        if ($ticketingDeadline) {
            $limit = $limit->min(Carbon::parse($ticketingDeadline));
        }

        return $limit->greaterThanOrEqualTo(now()->addHours($rule['min_hours'])) ? $limit : null;
    }

    /** Enregistre la date limite sur la reservation (meta.pay_before). */
    public static function hold(Booking $booking, CarbonInterface $deadline): void
    {
        $booking->update(['meta' => array_merge($booking->meta ?? [], ['pay_later' => true, 'pay_before' => $deadline->toIso8601String()])]);
    }

    public static function payBefore(Booking $booking): ?CarbonInterface
    {
        $iso = $booking->meta['pay_before'] ?? null;

        return $iso ? Carbon::parse($iso) : null;
    }

    /** Delai depasse : la reservation expire (et le dossier vol est annule). Renvoie true si elle a expire. */
    public static function expireIfDue(Booking $booking): bool
    {
        $limit = self::payBefore($booking);
        if ($booking->status !== 'awaiting_payment' || ! $limit || $limit->isFuture()) {
            return false;
        }

        if ($booking->bookable instanceof FlightBooking) {
            try {
                app(FlightBookingService::class)->cancelUnpaid($booking->bookable, 'Delai de paiement depasse');
            } catch (Throwable) {
                // dossier deja annule ou paye entre-temps : on ne touche pas au statut du paiement
                if ($booking->bookable->isPaid()) {
                    return false;
                }
            }
        }
        $booking->update(['status' => 'expired']);

        return true;
    }
}
