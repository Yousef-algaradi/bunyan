<?php
declare(strict_types=1);

namespace App\Services;

use Mpdf\Mpdf;

/**
 * Printed house plan PDF for the «ابنِ بيتك» builder: one 2D plan per floor
 * with dimensions (drawn locally with GD from the same plan JSON), room
 * table, final estimated price with market-price date/sources, and the
 * honest engineering-limits note. Arabic RTL via local IBM Plex Sans Arabic.
 */
final class BuilderPlanPdfService
{
    /**
     * @param array<string,mixed> $project
     * @param array<string,mixed> $plan
     * @param array<string,mixed> $price FinalPriceService::price() result
     */
    public function pdf(array $project, array $plan, array $price): string
    {
        $root = dirname(__DIR__, 2);
        // Versioned temp dir: stale font metrics cached by older builds
        // keep Arabic letters disconnected even after the OTL fix.
        $tempDir = $root . '/storage/mpdf-tmp-otl';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'P',
            'directionality' => 'rtl', 'tempDir' => $tempDir,
            'fontDir' => [$root . '/public/assets/fonts'],
            'fontdata' => ['ibmplex' => [
                'R' => 'IBMPlexSansArabic-Regular.ttf',
                'B' => 'IBMPlexSansArabic-Bold.ttf',
                // Without OTL shaping mPDF renders Arabic letters disconnected.
                'useOTL' => 0xFF,
            ]],
            'default_font' => 'ibmplex',
            'margin_top' => 14, 'margin_bottom' => 14, 'margin_left' => 14, 'margin_right' => 14,
        ]);
        $mpdf->SetTitle('مخطط ' . (string) $project['name'] . ' | بُنيان');
        $mpdf->SetAuthor('BUNYAN | بُنيان');
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetHTMLFooter(
            '<div dir="rtl" style="font-family:ibmplex;font-size:8pt;color:#777D78;text-align:center">'
            . 'بُنيان — من منتجات يوسف — مخطط تصوّري مبدئي وسعر تقديري — صفحة {PAGENO} من {nbpg}</div>'
        );
        $mpdf->WriteHTML($this->html($project, $plan, $price));
        return (string) $mpdf->Output('', 'S');
    }

    /** @param array<string,mixed> $project @param array<string,mixed> $plan @param array<string,mixed> $price */
    private function html(array $project, array $plan, array $price): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $money = static fn (float $v): string => number_format($v, 0, '.', ',');
        $totalArea = 0.0;
        $floorsHtml = '';
        $floorIndex = 0;
        foreach ((array) ($plan['floors'] ?? []) as $floor) {
            $floorIndex++;
            $rows = '';
            foreach ((array) ($floor['rooms'] ?? []) as $room) {
                $w = (float) ($room['width'] ?? 0);
                $d = (float) ($room['depth'] ?? 0);
                $totalArea += $w * $d;
                $rows .= '<tr><td>' . $e($room['name'] ?? 'غرفة') . '</td>'
                    . '<td>' . $e(number_format($w, 2)) . ' × ' . $e(number_format($d, 2)) . ' م</td>'
                    . '<td>' . $e(number_format($w * $d, 2)) . ' م²</td></tr>';
            }
            $img = $this->floorImage($floor);
            // Each floor starts on its own page so its heading never orphans
            // at the bottom of the previous floor's page.
            $floorsHtml .= ($floorIndex > 1 ? '<pagebreak />' : '')
                . '<h2>' . $e($floor['name'] ?? 'طابق') . '</h2>'
                . ($img !== '' ? '<div style="text-align:center"><img src="' . $img . '" style="max-width:100%"></div>' : '')
                . '<table><tr><th>الغرفة</th><th>الأبعاد</th><th>المساحة</th></tr>' . $rows . '</table>';
        }
        $lines = '';
        $zeroCount = 0;
        $qty = static fn (float $v): string => rtrim(rtrim(number_format($v, 2), '0'), '.');
        foreach ((array) ($price['lines'] ?? []) as $line) {
            if ((float) ($line['amount'] ?? 0) <= 0.0) {
                $zeroCount += max(1, (int) round((float) ($line['quantity'] ?? 1)));
                continue;
            }
            $lines .= '<tr><td>' . $e($line['label'] ?? '') . '</td>'
                . '<td>' . $e($qty((float) ($line['quantity'] ?? 0))) . ' ' . $e($line['unit'] ?? '') . '</td>'
                . '<td>' . $e($money((float) ($line['unit_price'] ?? 0))) . '</td>'
                . '<td>' . $e($money((float) ($line['amount'] ?? 0))) . '</td></tr>';
        }
        if ($zeroCount > 0) {
            $lines .= '<tr><td>قطع أثاث صغيرة — ضمن التشطيب</td><td>' . $e($zeroCount)
                . ' قطعة</td><td>—</td><td>0</td></tr>';
        }
        return '<style>body{font-family:ibmplex;color:#252A28}h1{color:#183D32;font-size:20pt;margin:0 0 4px}'
            . 'h2{color:#183D32;font-size:14pt;margin:16px 0 6px;border-bottom:2px solid #C99B52;padding-bottom:4px}'
            . 'table{width:100%;border-collapse:collapse;margin:6px 0 12px}th{background:#183D32;color:#F7F5EF;padding:6px;text-align:right}'
            . 'td{border:1px solid #E8E5DC;padding:6px}.price{background:#183D32;color:#F7F5EF;border-radius:8px;padding:14px;text-align:center}'
            . '.price b{font-size:20pt;color:#E7C987}.note{background:#F7F5EF;border:1px solid #C99B52;border-radius:8px;padding:10px}'
            . '.muted{color:#5C645E;font-size:9pt}</style>'
            . '<table style="margin:0"><tr>'
            . '<td style="border:0;padding:0;width:52px"><img src="'
            . dirname(__DIR__, 2) . '/public/assets/brand/logo-icon.svg" width="46"></td>'
            . '<td style="border:0;padding:0"><h1>مخطط ' . $e($project['name']) . '</h1></td>'
            . '</tr></table>'
            . '<p class="muted">بُنيان — ابنِ بيتك بنفسك · من منتجات يوسف · '
            . 'الأرض ' . $e(number_format((float) ($project['land_length'] ?? 0), 1)) . ' × '
            . $e(number_format((float) ($project['land_width'] ?? 0), 1)) . ' م · '
            . 'إجمالي مساحة الغرف ' . $e(number_format($totalArea, 1)) . ' م² · '
            . $e((int) ($project['floors_count'] ?? 1)) . ' دور</p>'
            . $floorsHtml
            . '<pagebreak /><h2>السعر النهائي التقديري</h2>'
            . '<div class="price">السعر النهائي التقديري<br><b>' . $e($money((float) ($price['total'] ?? 0))) . ' ر.ي</b><br>'
            . 'الهيكل والبناء ' . $e($money((float) ($price['structure'] ?? 0)))
            . ' · التشطيب ' . $e($money((float) ($price['finishing'] ?? 0)))
            . ' · الأثاث ' . $e($money((float) ($price['furniture'] ?? 0))) . '<br>'
            . '<span style="font-size:9pt">بأسعار سوق صنعاء · آخر تحديث موثق: '
            . $e($price['updated_at'] ?? '—') . ' · ' . $e($price['source_summary'] ?? '') . '</span></div>'
            . ($lines !== '' ? '<table><tr><th>البند</th><th>الكمية</th><th>سعر السوق</th><th>المبلغ (ر.ي)</th></tr>' . $lines . '</table>' : '')
            . '<div class="note"><b>حدود هندسية بصراحة:</b> هذا مخطط تصوّري مبدئي يساعدك على تخيّل بيتك '
            . 'وتقدير كلفته قبل أن تخسر مالاً. قبل التنفيذ والترخيص اعرضه على مهندس معماري وإنشائي '
            . 'لاعتماد الأساسات والأعمدة والتسليح والمخططات التنفيذية. السعر تقديري بأسعار سوق بتاريخها '
            . 'وقد يتغير بتغير السوق والموقع ومواصفات التنفيذ.</div>';
    }

    /** Draw one floor as a dimensioned 2D plan PNG (data URI), or '' without GD. @param array<string,mixed> $floor */
    private function floorImage(array $floor): string
    {
        if (!extension_loaded('gd')) {
            return '';
        }
        $rooms = (array) ($floor['rooms'] ?? []);
        if ($rooms === []) {
            return '';
        }
        $maxX = 0.0;
        $maxY = 0.0;
        foreach ($rooms as $room) {
            $maxX = max($maxX, (float) $room['x'] + (float) $room['width']);
            $maxY = max($maxY, (float) $room['y'] + (float) $room['depth']);
        }
        $scale = 46;
        $pad = 46;
        $w = (int) ($maxX * $scale) + $pad * 2;
        $h = (int) ($maxY * $scale) + $pad * 2;
        $img = imagecreatetruecolor(max(50, $w), max(50, $h));
        $bg = imagecolorallocate($img, 247, 245, 239);
        $green = imagecolorallocate($img, 24, 61, 50);
        $gold = imagecolorallocate($img, 201, 155, 82);
        $fill = imagecolorallocate($img, 255, 255, 255);
        $soft = imagecolorallocate($img, 232, 223, 206);
        imagefill($img, 0, 0, $bg);
        $font = dirname(__DIR__, 2) . '/public/assets/fonts/IBMPlexSansArabic-Regular.ttf';
        $hasFont = is_file($font) && function_exists('imagettftext');
        foreach ($rooms as $room) {
            $x1 = $pad + (int) ((float) $room['x'] * $scale);
            $y1 = $pad + (int) ((float) $room['y'] * $scale);
            $x2 = $pad + (int) (((float) $room['x'] + (float) $room['width']) * $scale);
            $y2 = $pad + (int) (((float) $room['y'] + (float) $room['depth']) * $scale);
            imagefilledrectangle($img, $x1, $y1, $x2, $y2, $fill);
            imagesetthickness($img, 3);
            imagerectangle($img, $x1, $y1, $x2, $y2, $green);
        }
        foreach ((array) ($floor['furniture'] ?? []) as $item) {
            $x1 = $pad + (int) ((float) ($item['x'] ?? 0) * $scale);
            $y1 = $pad + (int) ((float) ($item['y'] ?? 0) * $scale);
            $x2 = $pad + (int) (((float) ($item['x'] ?? 0) + (float) ($item['width'] ?? 0)) * $scale);
            $y2 = $pad + (int) (((float) ($item['y'] ?? 0) + (float) ($item['depth'] ?? 0)) * $scale);
            imagefilledrectangle($img, $x1, $y1, $x2, $y2, $soft);
            imagesetthickness($img, 1);
            imagerectangle($img, $x1, $y1, $x2, $y2, $gold);
        }
        // Room dimensions centred in each room on a light backing, drawn
        // after furniture so they are never clipped at walls or hidden.
        // GD does not shape Arabic; room names live in the table below.
        foreach ($rooms as $room) {
            $cx = $pad + (int) (((float) $room['x'] + (float) $room['width'] / 2) * $scale);
            $cy = $pad + (int) (((float) $room['y'] + (float) $room['depth'] / 2) * $scale);
            $label = number_format((float) $room['width'], 1) . ' x ' . number_format((float) $room['depth'], 1);
            if ($hasFont && (float) $room['width'] < 1.6) {
                $box = imagettfbbox(11, 90, $font, $label);
                $th = abs($box[5] - $box[1]);
                imagefilledrectangle($img, $cx - 9, $cy - (int) ($th / 2) - 4, $cx + 7, $cy + (int) ($th / 2) + 4, $bg);
                imagettftext($img, 11, 90, $cx + 4, $cy + (int) ($th / 2), $green, $font, $label);
            } elseif ($hasFont) {
                $box = imagettfbbox(11, 0, $font, $label);
                $tw = abs($box[2] - $box[0]);
                imagefilledrectangle($img, $cx - (int) ($tw / 2) - 4, $cy - 9, $cx + (int) ($tw / 2) + 4, $cy + 7, $bg);
                imagettftext($img, 11, 0, $cx - (int) ($tw / 2), $cy + 4, $green, $font, $label);
            } else {
                imagestring($img, 3, $cx - 20, $cy - 6, $label, $green);
            }
        }
        // Outer dimensions.
        imagesetthickness($img, 2);
        imageline($img, $pad, $pad - 18, $pad + (int) ($maxX * $scale), $pad - 18, $gold);
        imageline($img, $pad - 18, $pad, $pad - 18, $pad + (int) ($maxY * $scale), $gold);
        $dimX = number_format($maxX, 2) . ' m';
        $dimY = number_format($maxY, 2) . ' m';
        if ($hasFont) {
            imagettftext($img, 12, 0, $pad + (int) ($maxX * $scale / 2) - 24, $pad - 24, $green, $font, $dimX);
            imagettftext($img, 12, 90, $pad - 26, $pad + (int) ($maxY * $scale / 2) + 24, $green, $font, $dimY);
        }
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);
        return 'data:image/png;base64,' . base64_encode($png);
    }
}
