<?php

namespace App\Models\Divertissement;

use App\Models\Booking;
use App\Models\Concerns\HasPublishingStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// DIVERTISSEMENT module (skeleton) - billetterie evenements.
class Event extends Model
{
    /** Type de seance au programme d'une salle (cinema, salle de spectacle). */
    public const FORMATS = [
        'film' => 'Film',
        'serie' => 'Serie',
        'spectacle' => 'Spectacle',
        'concert' => 'Concert',
    ];

    /** Categorie de la billetterie correspondant a chaque format. */
    public const FORMAT_CATEGORIES = [
        'film' => 'cinema',
        'serie' => 'cinema',
        'spectacle' => 'spectacle',
        'concert' => 'concert',
    ];

    /** Une reservation non payee garde ses places pendant ce delai (minutes). */
    public const HOLD_MINUTES = 30;

    use HasPublishingStatus;
    use \App\Models\Concerns\HasPromotion;

    protected $fillable = [
        'organizer_id', 'business_id', 'format', 'genre', 'duration_minutes', 'language', 'age_rating', 'title', 'slug', 'category', 'description', 'venue',
        'city', 'country', 'starts_at', 'ends_at', 'price', 'currency',
        'capacity', 'image', 'is_active', 'status', 'rejection_reason', 'discount_percent', 'promo_label', 'promo_ends_at',
    ];

    protected $appends = ['image_url', 'promo', 'final_price'];

    /** Prix du billet apres promotion. */
    public function getFinalPriceAttribute(): ?float
    {
        return $this->promoPrice($this->price);
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'promo_ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $event) {
            $event->slug ??= Str::slug($event->title).'-'.Str::random(6);
        });
    }

    public function organizer()
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /** Salle (cinema, salle de spectacle) ou a lieu la seance. */
    public function business()
    {
        return $this->belongsTo(\App\Models\Guide\Business::class);
    }

    /**
     * Programme d'une salle : seances a venir rattachees a sa fiche, ou
     * saisies par un partenaire avec exactement le nom de la salle comme lieu.
     */
    public function scopeAtVenue($query, \App\Models\Guide\Business $business)
    {
        return $query->where(fn ($q) => $q->where('business_id', $business->id)
            ->orWhere(fn ($q) => $q->whereNull('business_id')->where('venue', $business->name)));
    }

    /** Places deja prises : billets payes + reservations recentes en attente de paiement. */
    public function seatsTaken(): int
    {
        return (int) $this->bookings()
            ->where(fn ($q) => $q->where('status', 'confirmed')
                ->orWhere(fn ($q) => $q->where('status', 'awaiting_payment')->where('created_at', '>=', now()->subMinutes(self::HOLD_MINUTES))))
            ->sum('quantity');
    }

    /** Places restantes, ou null si la jauge n'est pas limitee (capacite 0). */
    public function seatsLeft(): ?int
    {
        return $this->capacity > 0 ? max(0, $this->capacity - $this->seatsTaken()) : null;
    }

    /** Heure de Brazzaville "naive" : les seances sont saisies et stockees en heure du Congo. */
    public static function localNow(): \Illuminate\Support\Carbon
    {
        return \Illuminate\Support\Carbon::parse(now('Africa/Brazzaville')->format('Y-m-d H:i:s'), config('app.timezone'));
    }

    /** Billetterie ouverte : publiee, active et pas encore commencee depuis plus de 15 min. */
    public function isOnSale(): bool
    {
        return $this->is_active && $this->status === 'published'
            && $this->starts_at && $this->starts_at->gt(self::localNow()->subMinutes(15));
    }

    /**
     * Verifie qu'on peut vendre [quantity] billets pour cette seance.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function assertCanSell(int $quantity): void
    {
        if (! $this->isOnSale()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => 'La billetterie de cette seance est fermee.']);
        }
        $left = $this->seatsLeft();
        if ($left !== null && $quantity > $left) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'quantity' => $left === 0 ? 'Cette seance est complete.' : "Il ne reste que {$left} place(s) pour cette seance.",
            ]);
        }
    }

    public function bookings()
    {
        return $this->morphMany(Booking::class, 'bookable');
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        // Demo listings store a full external photo URL directly; real
        // partner uploads store a Storage-disk-relative path.
        return str_starts_with($this->image, 'http')
            ? $this->image
            : Storage::disk('public')->url($this->image);
    }
}
