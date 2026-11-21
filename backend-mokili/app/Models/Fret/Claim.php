<?php

namespace App\Models\Fret;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** FRET : reclamation sur une commande payee (retard, perte, dommage...). */
class Claim extends Model
{
    protected $table = 'fret_reclamations';

    public const REASONS = ['retard' => 'Retard', 'perte' => 'Perte', 'dommage' => 'Dommage', 'facturation' => 'Facturation', 'autre' => 'Autre'];

    protected $fillable = ['reference', 'quote_id', 'user_id', 'reason', 'description', 'status'];

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->reference ??= 'REC-'.strtoupper(Str::random(8));
        });
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
