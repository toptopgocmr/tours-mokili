<?php

namespace App\Services\Fret;

use App\Models\Fret\QuoteRequest;

/**
 * Devis automatique d'apres la demande : poids taxable (reel ou volumetrique),
 * mode (aerien, maritime, routier), national / international, type de
 * marchandise, services demandes. Grille dans config/catalogue.php (fret.tarifs).
 *
 * @return array{lines: array<int, array{label: string, kind: string, amount: float}>, total: float, chargeable_weight: ?float, transit_days: int, exclusions: ?string}
 */
class QuoteCalculator
{
    public function calculate(QuoteRequest $r): array
    {
        $t = config('catalogue.fret.tarifs');
        $mode = in_array($r->mode, ['air', 'mer', 'route'], true) ? $r->mode : 'route';
        $scope = $r->scope;
        $packages = max(1, (int) ($r->packages ?: 1));
        $services = $r->services ?? [];
        $lines = [];
        $chargeable = null;

        $isVehicle = $r->cargo_type === 'vehicule';
        $isContainer = $r->cargo_type === 'conteneur' || ($mode === 'mer' && $r->load_type === 'FCL');

        // 1. Transport
        if ($isVehicle) {
            $unit = $t['vehicle'][$mode][$scope];
            $transport = $unit * $packages;
            $label = "Transport de vehicule ({$packages} x ".$this->fmt($unit).' FCFA)';
        } elseif ($isContainer && $mode === 'mer') {
            $type = strtoupper((string) ($r->container_type ?: '20GP'));
            $unit = $t['container']['mer'][$type] ?? $t['container']['mer']['20GP'];
            $count = max(1, (int) ($r->packages ?: 1));
            $transport = $unit * $count * ($scope === 'national' ? 0.5 : 1);
            $label = "Fret maritime conteneur complet {$type} ({$count} x ".$this->fmt($unit).' FCFA)';
        } elseif ($isContainer) {
            $unit = $t['container']['route'][$scope] * (str_starts_with(strtoupper((string) $r->container_type), '40') ? 1.5 : 1);
            $transport = $unit * $packages;
            $label = "Transport conteneur par camion ({$packages} x ".$this->fmt($unit).' FCFA)';
        } elseif ($mode === 'mer') {
            $volume = (float) ($r->volume_m3 ?: 0) ?: $this->volumeFromDimensions($r->dimensions, $packages);
            $units = max(1, $volume, (float) $r->weight_kg / 1000);
            $rate = $t['mer_lcl'][$scope];
            $transport = $units * $rate;
            $chargeable = (float) $r->weight_kg ?: null;
            $label = 'Fret maritime groupage (LCL) : '.$this->fmt($units, 2).' unite(s) payante(s) x '.$this->fmt($rate).' FCFA';
        } elseif ($r->offer && $r->offer->mode === $mode) {
            $chargeable = $this->chargeableWeight($r, $mode, $t);
            $rate = (float) $r->offer->price_per_kg;
            $transport = $chargeable * $rate;
            $label = 'Transport '.$r->offer->title.' ('.$this->fmt($chargeable, 1).' kg x '.$this->fmt($rate).' FCFA)';
        } else {
            $chargeable = $this->chargeableWeight($r, $mode, $t);
            $rate = $t['per_kg'][$mode][$scope];
            $transport = $chargeable * $rate;
            $label = 'Transport '.mb_strtolower($r->mode_label).' '.($scope === 'national' ? 'national' : 'international')
                .' ('.$this->fmt($chargeable, 1).' kg taxables x '.$this->fmt($rate).' FCFA)';
        }
        $transport = max($transport, $t['minimum'][$mode]);
        $lines[] = ['label' => $label, 'kind' => 'included', 'amount' => $this->round($transport)];

        // 2. Frais fixes et surcharges
        $lines[] = ['label' => 'Frais de dossier et documents de transport', 'kind' => 'included', 'amount' => (float) $t['dossier'][$mode]];
        if ($r->dangerous_goods) {
            $pct = (int) round($t['dangerous_surcharge'] * 100);
            $lines[] = ['label' => "Surcharge marchandise dangereuse / reglementee (+{$pct} %)", 'kind' => 'included', 'amount' => $this->round($transport * $t['dangerous_surcharge'])];
        }

        // 3. Services demandes
        $s = $t['services'];
        $kg = (float) ($chargeable ?? $r->weight_kg ?? 0);
        if (in_array('pickup', $services, true)) {
            $lines[] = ['label' => "Enlevement a {$r->origin_city}", 'kind' => 'included', 'amount' => $this->round(max($s['pickup']['min'], $kg * $s['pickup']['per_kg']))];
        }
        if (in_array('delivery', $services, true)) {
            $lines[] = ['label' => "Livraison a domicile a {$r->destination_city}", 'kind' => 'included', 'amount' => $this->round(max($s['delivery']['min'], $kg * $s['delivery']['per_kg']))];
        }
        if (in_array('packing', $services, true) && ! $isVehicle && ! $isContainer) {
            $lines[] = ['label' => "Emballage ({$packages} colis)", 'kind' => 'included', 'amount' => (float) $s['packing'] * $packages];
        }
        if (in_array('storage', $services, true)) {
            $lines[] = ['label' => "Entreposage (jusqu'a 7 jours)", 'kind' => 'included', 'amount' => (float) $s['storage']];
        }
        if (in_array('insurance', $services, true)) {
            $lines[] = (float) $r->declared_value > 0
                ? ['label' => 'Assurance ad valorem (1,5 % de '.$this->fmt((float) $r->declared_value).' FCFA declares)', 'kind' => 'included', 'amount' => $this->round(max($s['insurance_min'], (float) $r->declared_value * $s['insurance_rate']))]
                : ['label' => 'Assurance : 1,5 % de la valeur declaree (valeur a communiquer)', 'kind' => 'estimated', 'amount' => (float) $s['insurance_min']];
        }
        if ($scope === 'international' && in_array('customs', $services, true)) {
            $lines[] = ['label' => 'Formalites de dedouanement (transitaire agree)', 'kind' => 'included', 'amount' => (float) $s['customs']];
        }
        if ($scope === 'international') {
            $lines[] = ['label' => 'Droits et taxes de douane (au reel, payes a l\'administration)', 'kind' => 'third_party', 'amount' => 0.0];
        }

        $total = collect($lines)->whereIn('kind', ['included', 'estimated'])->sum('amount');

        return [
            'lines' => $lines,
            'total' => $this->round($total),
            'chargeable_weight' => $chargeable !== null ? round($chargeable, 2) : null,
            'transit_days' => $t['transit_days'][$mode][$scope],
            'exclusions' => $scope === 'international'
                ? 'Droits et taxes de douane, frais de port ou d\'aeroport a destination, stockage au-dela des delais.'
                : null,
        ];
    }

    /** Poids taxable : le plus grand du poids reel et du poids volumetrique (L x l x H / diviseur). */
    public function chargeableWeight(QuoteRequest $r, string $mode, array $t): float
    {
        $real = (float) ($r->weight_kg ?? 0);
        $divisor = $t['divisor'][$mode] ?? 5000;
        $cm3 = $r->volume_m3 ? (float) $r->volume_m3 * 1_000_000 : $this->volumeFromDimensions($r->dimensions, max(1, (int) ($r->packages ?: 1))) * 1_000_000;
        $volumetric = $cm3 / $divisor;

        return max($real, $volumetric, $r->cargo_type === 'documents' ? 0.5 : 1);
    }

    /** "120x80x60" (cm) x colis -> m3. */
    public function volumeFromDimensions(?string $dims, int $packages = 1): float
    {
        if (! $dims || ! preg_match_all('/\d+(?:[.,]\d+)?/', $dims, $m) || count($m[0]) < 3) {
            return 0.0;
        }
        [$l, $w, $h] = array_map(fn ($v) => (float) str_replace(',', '.', $v), array_slice($m[0], 0, 3));

        return $l * $w * $h / 1_000_000 * $packages;
    }

    private function round(float $v): float
    {
        return (float) (round($v / 50) * 50);
    }

    private function fmt(float $v, int $dec = 0): string
    {
        return number_format($v, $dec, ',', ' ');
    }
}
