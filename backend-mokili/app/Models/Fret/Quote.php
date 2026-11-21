<?php

namespace App\Models\Fret;

use App\Models\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * FRET : devis (une version par revision). Accepte, il devient une commande :
 * reservation a payer (Booking) + expedition avec code de suivi (Shipment).
 */
class Quote extends Model
{
    protected $table = 'freight_quotes';

    /** Types de lignes : comprise dans le total, estimee, non incluse, facturee par un tiers (douane). */
    public const LINE_KINDS = [
        'included' => 'Inclus',
        'estimated' => 'Estime',
        'excluded' => 'Non inclus',
        'third_party' => 'Facture par un tiers',
    ];

    protected $fillable = [
        'reference', 'quote_request_id', 'version', 'status', 'lines', 'total_amount', 'currency',
        'chargeable_weight', 'is_firm', 'is_automatic', 'transit_days', 'valid_until', 'conditions',
        'exclusions', 'created_by', 'order_reference', 'booking_id', 'shipment_id', 'accepted_at',
        'cancelled_at', 'pickup_instructions',
    ];

    protected $appends = ['title'];

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'total_amount' => 'decimal:2',
            'chargeable_weight' => 'decimal:2',
            'is_firm' => 'boolean',
            'is_automatic' => 'boolean',
            'valid_until' => 'date:Y-m-d',
            'accepted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $q) {
            $q->reference ??= 'DEV-'.strtoupper(Str::random(8));
        });
    }

    public function request()
    {
        return $this->belongsTo(QuoteRequest::class, 'quote_request_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function claims()
    {
        return $this->hasMany(Claim::class);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->endOfDay()->isPast();
    }

    /** Titre affiche au checkout et sur le recu. */
    public function getTitleAttribute(): string
    {
        $r = $this->relationLoaded('request') ? $this->request : $this->request()->first();

        return $r ? "Fret {$r->mode_label} {$r->origin_city} -> {$r->destination_city}" : 'Devis fret MOKILI TOUR';
    }
}
