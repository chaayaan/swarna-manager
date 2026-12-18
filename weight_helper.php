<?php
/**
 * weight_helper.php — the ONE calculation helper.
 * Traditional Bangladeshi gold weight:
 *   1 Vori = 16 Ana,  1 Ana = 6 Roti,  1 Roti = 10 Point
 *   1 Vori = 11.664 gram   → 1 Point = 0.01215 gram
 * Everything is stored in GRAM in the database.
 */
declare(strict_types=1);

const GRAM_PER_VORI   = 11.664;
const ANA_PER_VORI    = 16;
const ROTI_PER_ANA    = 6;
const POINT_PER_ROTI  = 10;
const POINT_PER_ANA   = ROTI_PER_ANA * POINT_PER_ROTI;     // 60
const POINT_PER_VORI  = ANA_PER_VORI * POINT_PER_ANA;      // 960
const GRAM_PER_POINT  = GRAM_PER_VORI / POINT_PER_VORI;    // 0.01215

/** Vori/Ana/Roti/Point → gram */
function traditional_to_gram(float $vori, float $ana = 0, float $roti = 0, float $point = 0): float
{
    $points = $vori * POINT_PER_VORI + $ana * POINT_PER_ANA + $roti * POINT_PER_ROTI + $point;
    return round(max(0, $points) * GRAM_PER_POINT, 5);
}

/** gram → ['vori'=>, 'ana'=>, 'roti'=>, 'point'=>] */
function gram_to_traditional(float $gram): array
{
    $points = (int)round(max(0, $gram) / GRAM_PER_POINT);
    $vori   = intdiv($points, POINT_PER_VORI);  $points %= POINT_PER_VORI;
    $ana    = intdiv($points, POINT_PER_ANA);   $points %= POINT_PER_ANA;
    $roti   = intdiv($points, POINT_PER_ROTI);  $points %= POINT_PER_ROTI;
    return ['vori' => $vori, 'ana' => $ana, 'roti' => $roti, 'point' => $points];
}

/** gram → "2 Vori 3 Ana 4 Roti 5 Point (25.432 g)" */
function format_weight(float|string|null $gram, bool $withGram = true): string
{
    $gram = (float)$gram;
    $t = gram_to_traditional($gram);
    $parts = [];
    foreach (['vori' => 'Vori', 'ana' => 'Ana', 'roti' => 'Roti', 'point' => 'Point'] as $k => $label) {
        if ($t[$k] > 0) $parts[] = $t[$k] . ' ' . $label;
    }
    $text = $parts ? implode(' ', $parts) : '0 Vori';
    return $withGram ? $text . ' (' . number_format($gram, 3) . ' g)' : $text;
}

/** Read the 4 weight inputs (prefix_vori, prefix_ana ...) and return gram. */
function weight_from_input(array $src, string $prefix = 'w'): float
{
    return traditional_to_gram(
        (float)($src[$prefix . '_vori'] ?? 0),
        (float)($src[$prefix . '_ana'] ?? 0),
        (float)($src[$prefix . '_roti'] ?? 0),
        (float)($src[$prefix . '_point'] ?? 0),
    );
}

/** gram → decimal vori (e.g. 1.5 vori) */
function gram_to_vori(float $gram): float
{
    return $gram / GRAM_PER_VORI;
}

/** Price of gold by weight: (gram / 11.664) × price per vori */
function calc_subtotal(float $gram, float $pricePerVori): float
{
    return round(gram_to_vori($gram) * $pricePerVori, 2);
}

/** subtotal + making charge − discount */
function calc_total(float $subtotal, float $making, float $discount): float
{
    return max(0, round($subtotal + $making - $discount, 2));
}

function calc_due(float|string $total, float|string $paid): float
{
    return max(0, round((float)$total - (float)$paid, 2));
}

/** 'paid' | 'partial' | 'due' */
function payment_status(float|string $total, float|string $paid): string
{
    $total = (float)$total;
    $paid  = (float)$paid;
    return match (true) {
        $paid >= $total && $total > 0 => 'paid',
        $paid > 0                     => 'partial',
        default                       => 'due',
    };
}

/**
 * Renders the 4-box traditional weight input.
 * Names are  $prefix . '_vori' . $suffix  →  e.g. "w_vori"  or  "items[0][w_vori]" (prefix "items[0][w", suffix "]").
 */
function weight_input_html(string $prefix = 'w', float $gram = 0, string $label = 'Weight', string $suffix = ''): string
{
    $t = gram_to_traditional($gram);
    $boxes = [['vori', 'Vori', 999], ['ana', 'Ana', 15], ['roti', 'Roti', 5], ['point', 'Point', 9]];
    $html = '<div class="field"><label>' . htmlspecialchars($label) . '</label><div class="weight-grid">';
    foreach ($boxes as [$key, $name, $max]) {
        $val = $gram > 0 ? $t[$key] : '';
        $html .= '<div class="wbox"><input type="number" inputmode="numeric" min="0" max="' . $max . '" step="1"'
            . ' name="' . htmlspecialchars($prefix . '_' . $key . $suffix) . '" value="' . $val . '" placeholder="0" data-w="' . $key . '">'
            . '<span>' . $name . '</span></div>';
    }
    $html .= '</div><div class="hint"><i class="bi bi-arrow-repeat"></i> = <b data-out="gram">0.000</b> gram</div></div>';
    return $html;
}
