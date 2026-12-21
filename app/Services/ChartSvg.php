<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Pure server-side SVG bar chart renderer.
 * Zero JavaScript, strict XML/HTML escaping, CSP-safe.
 */
class ChartSvg
{
    /**
     * Render a responsive vertical bar chart as inline `<svg>` markup.
     *
     * @param array<int, string> $labels
     * @param array<int, float|int> $values
     */
    public static function bars(array $labels, array $values, string $ariaLabel = 'Sales bar chart'): string
    {
        $width = 760;
        $height = 230;
        $padL = 62;
        $padR = 16;
        $padT = 18;
        $padB = 34;
        $plotW = $width - $padL - $padR;
        $plotH = $height - $padT - $padB;
        $baseY = $padT + $plotH;

        $safeAria = self::esc($ariaLabel);
        $count = count($labels);

        if ($count === 0) {
            return sprintf(
                '<svg viewBox="0 0 %d %d" width="100%%" height="auto" role="img" aria-label="%s" class="chart-svg duty-chart" xmlns="http://www.w3.org/2000/svg">'
                . '<text x="%d" y="%d" text-anchor="middle" font-size="13" fill="#64748B">No data available</text>'
                . '</svg>',
                $width,
                $height,
                $safeAria,
                (int) ($width / 2),
                (int) ($height / 2)
            );
        }

        $cleanValues = [];
        $maxVal = 0.0;
        for ($i = 0; $i < $count; $i++) {
            $v = max(0.0, (float) ($values[$i] ?? 0.0));
            $cleanValues[] = $v;
            if ($v > $maxVal) {
                $maxVal = $v;
            }
        }

        $ticks = 4;
        $niceMax = $maxVal > 0.0 ? self::niceCeiling($maxVal, $ticks) : 1000.0;

        $parts = [];
        $parts[] = sprintf(
            '<svg viewBox="0 0 %d %d" width="100%%" height="auto" role="img" aria-label="%s" class="chart-svg duty-chart" xmlns="http://www.w3.org/2000/svg">',
            $width,
            $height,
            $safeAria
        );

        // Horizontal gridlines and Y-axis ticks
        for ($t = 0; $t <= $ticks; $t++) {
            $ratio = $t / $ticks;
            $y = round($baseY - ($ratio * $plotH), 2);
            $tickVal = $niceMax * $ratio;
            $stroke = $t === 0 ? '#CBD5E1' : '#E2E8F0';
            $dash = $t === 0 ? '' : ' stroke-dasharray="3 3"';

            $parts[] = sprintf(
                '<line x1="%d" y1="%.2f" x2="%d" y2="%.2f" stroke="%s" stroke-width="1"%s />',
                $padL,
                $y,
                $width - $padR,
                $y,
                $stroke,
                $dash
            );
            $parts[] = sprintf(
                '<text x="%d" y="%.2f" text-anchor="end" font-size="11" fill="#64748B">%s</text>',
                $padL - 8,
                $y + 4.0,
                self::esc(self::formatTick($tickVal))
            );
        }

        if ($maxVal <= 0.0) {
            $parts[] = sprintf(
                '<text x="%.2f" y="%.2f" text-anchor="middle" font-size="13" fill="#64748B">No approved sales recorded for this period</text>',
                $padL + ($plotW / 2),
                $padT + ($plotH / 2)
            );
        }

        // Bars and X-axis labels
        $slotW = $plotW / $count;
        $barW = min(44.0, max(6.0, $slotW * 0.62));
        $labelStep = $count <= 12 ? 1 : ($count <= 24 ? 2 : 3);

        for ($i = 0; $i < $count; $i++) {
            $val = $cleanValues[$i];
            $rawLabel = (string) ($labels[$i] ?? '');
            $cx = $padL + (($i + 0.5) * $slotW);

            if ($val > 0.0) {
                $barH = max(2.0, ($val / $niceMax) * $plotH);
                $x = $cx - ($barW / 2.0);
                $y = $baseY - $barH;
                $isPeak = ($val >= $maxVal - 0.001);
                $fill = $isPeak ? '#14213D' : '#335280';
                $tooltip = self::esc($rawLabel . ': LKR ' . number_format($val, 2));

                $parts[] = sprintf(
                    '<g><title>%s</title><rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" rx="3" fill="%s" /></g>',
                    $tooltip,
                    $x,
                    $y,
                    $barW,
                    $barH,
                    $fill
                );
            }

            if ($i % $labelStep === 0 || ($count > 12 && $i === $count - 1 && ($count - 1) % $labelStep !== 0 && $labelStep <= 2)) {
                $parts[] = sprintf(
                    '<text x="%.2f" y="%.2f" text-anchor="middle" font-size="11" fill="#64748B">%s</text>',
                    $cx,
                    $baseY + 18.0,
                    self::esc($rawLabel)
                );
            }
        }

        $parts[] = '</svg>';

        return implode('', $parts);
    }

    /**
     * Compute a human-friendly ceiling divisible by `$ticks`.
     */
    private static function niceCeiling(float $maxVal, int $ticks): float
    {
        if ($maxVal <= 0.0) {
            return (float) $ticks;
        }

        $rawStep = $maxVal / max(1, $ticks);
        $magnitude = pow(10.0, floor(log10($rawStep)));
        $normalized = $rawStep / $magnitude;

        if ($normalized <= 1.0) {
            $step = 1.0 * $magnitude;
        } elseif ($normalized <= 2.0) {
            $step = 2.0 * $magnitude;
        } elseif ($normalized <= 2.5) {
            $step = 2.5 * $magnitude;
        } elseif ($normalized <= 5.0) {
            $step = 5.0 * $magnitude;
        } else {
            $step = 10.0 * $magnitude;
        }

        return $step * $ticks;
    }

    private static function formatTick(float $value): string
    {
        if ($value <= 0.0) {
            return '0';
        }
        if ($value >= 1_000_000.0) {
            $m = $value / 1_000_000.0;
            return (fmod($m, 1.0) === 0.0 ? number_format($m, 0) : number_format($m, 1)) . 'M';
        }
        if ($value >= 1_000.0) {
            $k = $value / 1_000.0;
            return (fmod($k, 1.0) === 0.0 ? number_format($k, 0) : number_format($k, 1)) . 'K';
        }

        return number_format($value, 0);
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
