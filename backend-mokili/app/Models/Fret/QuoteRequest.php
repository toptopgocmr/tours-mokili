<?php

namespace App\Models\Fret;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** FRET : demande de devis d'un client (voir App\Services\Fret\FreightQuotes). */
class QuoteRequest extends Model
{
    protected $table = 'freight_quote_requests';

    public const STATUSES = [
        'DEMANDE_ENVOYEE' => 'Demande envoyee',
        'DEVIS_TRANSMIS' => 'Devis recu',
        'DEVIS_ACCEPTE' => 'Devis accepte',
        'ANNULE' => 'Annulee',
    ];

    public const CARGO_TYPES = [
        'documents' => 'Documents',
        'colis' => 'Colis',
        'marchandises' => 'Marchandises',
        'vehicule' => 'Vehicule',
        'conteneur' => 'Conteneur',
    ];

    public const SERVICES = [
        'pickup' => 'Enlevement a domicile',
        'packing' => 'Emballage',
        'insurance' => 'Assurance ad valorem',
        'customs' => 'Dedouanement',
        'storage' => 'Entreposage',
        'delivery' => 'Livraison a domicile',
    ];

    protected $fillable = [
        'reference', 'user_id', 'freight_offer_id', 'mode', 'origin_city', 'origin_country',
        'destination_city', 'destination_country', 'cargo_type', 'description', 'weight_kg',
        'volume_m3', 'dimensions', 'packages', 'load_type', 'container_type', 'declared_value',
        'desired_pickup_date', 'services', 'dangerous_goods', 'contact_name', 'contact_phone', 'status',
    ];

    protected $appends = ['mode_label', 'cargo_label', 'status_label', 'scope'];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:2',
            'volume_m3' => 'decimal:3',
            'declared_value' => 'decimal:2',
            'desired_pickup_date' => 'date:Y-m-d',
            'services' => 'array',
            'dangerous_goods' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $r) {
            $r->reference ??= 'DMD-'.strtoupper(Str::random(8));
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function offer()
    {
        return $this->belongsTo(FreightOffer::class, 'freight_offer_id');
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class)->orderByDesc('version');
    }

    /** Devis en cours (le plus recent non remplace). */
    public function currentQuote()
    {
        return $this->hasOne(Quote::class)->where('status', '!=', 'superseded')->latestOfMany('version');
    }

    public function getModeLabelAttribute(): string
    {
        return config('catalogue.fret.modes')[$this->mode] ?? (string) $this->mode;
    }

    public function getCargoLabelAttribute(): string
    {
        return self::CARGO_TYPES[$this->cargo_type] ?? (string) $this->cargo_type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getScopeAttribute(): string
    {
        return strtoupper((string) $this->origin_country) === strtoupper((string) $this->destination_country) ? 'national' : 'international';
    }
}
