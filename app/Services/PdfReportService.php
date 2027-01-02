<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Project;
use Mpdf\Mpdf;

/**
 * Arabic RTL project report via mPDF with the local IBM Plex Sans Arabic
 * TTF files in public/assets/fonts (no internet, no external fonts).
 * Shaping and text extraction were verified against mPDF 8.4 in phase 5.
 */
final class PdfReportService
{
    /** @param array<string,mixed> $report from ReportDataService::projectReport */
    public function projectPdf(array $report): string
    {
        $root = dirname(__DIR__, 2);
        // Versioned temp dir: stale font metrics cached by older builds
        // keep Arabic letters disconnected even after the OTL fix.
        $tempDir = $root . '/storage/mpdf-tmp-otl';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'directionality' => 'rtl',
            'tempDir' => $tempDir,
            'fontDir' => [$root . '/public/assets/fonts'],
            'fontdata' => [
                'ibmplex' => [
                    'R' => 'IBMPlexSansArabic-Regular.ttf',
                    'B' => 'IBMPlexSansArabic-Bold.ttf',
                    // Without OTL shaping mPDF renders Arabic letters disconnected.
                    'useOTL' => 0xFF,
                ],
            ],
            'default_font' => 'ibmplex',
            'margin_top' => 16,
            'margin_bottom' => 16,
            'margin_left' => 14,
            'margin_right' => 14,
        ]);
        $project = $report['project'];
        $mpdf->SetTitle('تقرير مشروع ' . (string) $project['name'] . ' | بُنيان');
        $mpdf->SetAuthor('BUNYAN | بُنيان');
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetHTMLFooter(
            '<div dir="rtl" style="font-family:ibmplex;font-size:8pt;color:#777D78;text-align:center">'
            . 'بُنيان BUNYAN — تقرير تقديري للتخطيط — صفحة {PAGENO} من {nbpg}</div>'
        );
        $mpdf->WriteHTML($this->html($report));
        return (string) $mpdf->Output('', 'S');
    }

    /** @param array<string,mixed> $r */
    private function html(array $r): string
    {
        $p = $r['project'];
        $base = (string) $p['base_currency'];
        $status = Project::STATUSES[(string) $p['status']] ?? (string) $p['status'];
        $h = '<style>
            body{font-family:ibmplex;color:#252A28;font-size:10.5pt;line-height:1.55}
            h1{color:#183D32;font-size:20pt;margin:0 0 2mm}
            h2{color:#183D32;font-size:13pt;border-bottom:1.6pt solid #C99B52;padding-bottom:1.2mm;margin:7mm 0 3mm}
            h3{color:#183D32;font-size:11pt;margin:4mm 0 2mm}
            table{width:100%;border-collapse:collapse;margin:2mm 0 4mm}
            th{background:#183D32;color:#fff;padding:2mm;text-align:right;font-size:9.5pt}
            td{border-bottom:0.4pt solid #E8E5DC;padding:1.8mm 2mm;font-size:9.5pt;vertical-align:top}
            .muted{color:#777D78}.gold{color:#9A7434}
            .kpi{border:0.6pt solid #E8E5DC;background:#F7F5EF;padding:3mm}
            .kpi b{color:#183D32;font-size:13pt}
            .warn{border:0.8pt solid #C99B52;background:#FBF6EA;padding:3mm;font-size:9.5pt}
            .num{direction:ltr;text-align:left}
        </style>';
        $h .= '<div dir="rtl">';
        $h .= '<div class="muted">BUNYAN | بُنيان — نظام تخطيط وإدارة البناء</div>';
        $h .= '<h1>تقرير مشروع: ' . e($p['name']) . '</h1>';
        $h .= '<div class="muted">تاريخ التقرير: ' . e($r['generated_at'])
            . ' · الحالة: ' . e($status) . ' · العملة الأساسية: ' . e($base) . '</div>';

        $finance = $r['finance'];
        $cost = $r['cost'];
        $h .= '<h2>ملخص مالي وتنفيذي</h2><table><tr>'
            . '<td class="kpi">الميزانية المخططة<br><b>' . e(money($finance['planned'], $base)) . '</b></td>'
            . '<td class="kpi">المصروفات الفعلية<br><b>' . e(money($finance['actual'], $base)) . '</b></td>'
            . '<td class="kpi">المتبقي<br><b>' . e(money($finance['remaining'], $base)) . '</b></td>'
            . '<td class="kpi">نسبة الإنجاز<br><b>' . e(num($finance['progress'], 1)) . '%</b></td>'
            . '</tr><tr>'
            . '<td class="kpi">التكلفة التقديرية BOQ<br><b>' . e(money($cost['total_converted'], $base)) . '</b></td>'
            . '<td class="kpi">الفرق عن الميزانية<br><b>' . e($cost['budget_difference'] === null ? '—' : money($cost['budget_difference'], $base)) . '</b></td>'
            . '<td class="kpi">بنود BOQ<br><b>' . e(count($r['boq_items'])) . '</b>'
            . ($cost['incomplete_count'] > 0 ? '<br><span class="gold">منها ' . e($cost['incomplete_count']) . ' غير مكتمل التسعير</span>' : '')
            . '</td>'
            . '<td class="kpi">المستندات المرفقة<br><b>' . e($r['documents_count']) . '</b></td>'
            . '</tr></table>';
        $h .= '<p class="muted">كل الإجماليات بالعملة الأساسية من مبالغ محولة محفوظة مع كل عملية بسعر صرفها اليدوي؛ لا تُجمع عملات مختلفة مباشرة.</p>';

        $h .= '<h2>بيانات المشروع والأرض</h2>' . $this->kvTable([
            'الوصف' => (string) ($p['description'] ?? '—'),
            'موقع البناء' => (string) ($p['location'] ?? '—'),
            'المالك' => (string) ($p['owner_name'] ?? '—'),
            'المهندس المسند' => (string) ($p['engineer_name'] ?? '—'),
            'مساحة الأرض' => $p['land_area'] === null ? '—' : num($p['land_area']) . ' م²',
            'طول الأرض × عرضها' => ($p['land_length'] === null || $p['land_width'] === null) ? '—' : num($p['land_length']) . ' × ' . num($p['land_width']) . ' م',
            'عدد الطوابق' => (string) $p['floors_count'],
            'مساحة البناء' => $p['building_area'] === null ? '—' : num($p['building_area']) . ' م²',
            'تاريخ البداية' => (string) ($p['start_date'] ?? '—'),
            'تاريخ النهاية المتوقع' => (string) ($p['expected_end_date'] ?? '—'),
            'ميزانية المشروع المعلنة' => money($p['budget_amount'], $base),
        ]);

        $h .= '<h2>المبنى والطوابق والغرف</h2>';
        if ($r['structure'] === []) {
            $h .= '<p class="muted">لا مبانٍ مسجلة بعد في هذا المشروع.</p>';
        }
        foreach ($r['structure'] as $building) {
            $h .= '<h3>' . e($building['name']) . '</h3>';
            if (($building['floors'] ?? []) === []) {
                $h .= '<p class="muted">لا طوابق مسجلة.</p>';
                continue;
            }
            foreach ($building['floors'] as $floor) {
                $h .= '<p><b>' . e($floor['name']) . '</b> — رقم ' . e($floor['floor_number'])
                    . ' · الارتفاع ' . e(num($floor['height'])) . ' م'
                    . ' · المساحة ' . e($floor['area'] === null ? '—' : num($floor['area']) . ' م²')
                    . ' · مجموع مساحات الغرف ' . e(num($floor['rooms_area'] ?? 0)) . ' م²</p>';
                if (($floor['rooms'] ?? []) !== []) {
                    $rows = [];
                    foreach ($floor['rooms'] as $room) {
                        $rows[] = [e($room['name']), e(num($room['length_m'])), e(num($room['width_m'])), e(num($room['height_m'])), e(num($room['area']))];
                    }
                    $h .= $this->table(['الغرفة', 'الطول (م)', 'العرض (م)', 'الارتفاع (م)', 'المساحة (م²)'], $rows);
                }
            }
        }

        $h .= '<h2>المخططات المعمارية 2D</h2>';
        if ($r['plans'] === []) {
            $h .= '<p class="muted">لا مخططات محفوظة بعد.</p>';
        } else {
            $rows = [];
            foreach ($r['plans'] as $plan) {
                $rows[] = [
                    e($plan['name']), e($plan['floor_name'] ?? '—'), e('إصدار ' . $plan['current_version']),
                    e($plan['walls_count']), e($plan['rooms_count']), e($plan['openings_count']), e(num($plan['rooms_area'])),
                ];
            }
            $h .= $this->table(['المخطط', 'الطابق', 'الإصدار', 'جدران', 'غرف', 'فتحات', 'مساحة الغرف (م²)'], $rows);
            $h .= '<p class="muted">المخططات نفسها تُفتح في محرر 2D والعرض 3D داخل بُنيان؛ هذا التقرير يلخص بياناتها المحفوظة.</p>';
        }

        if (is_array($r['results'])) {
            $t = $r['results']['totals'] ?? [];
            $h .= '<h2>آخر حساب كميات تقديري</h2>' . $this->kvTable([
                'مساحة الغرف' => num($t['rooms_area'] ?? 0) . ' م²',
                'مساحة الجدران الإجمالية' => num($t['gross_wall_area'] ?? 0) . ' م²',
                'مساحة الفتحات' => num($t['openings_area'] ?? 0) . ' م²',
                'مساحة الجدران الصافية' => num($t['net_wall_area'] ?? 0) . ' م²',
                'حجم الجدران' => num($t['wall_volume'] ?? 0) . ' م³',
                'عدد البلوك التقديري' => isset($r['results']['blocks']['count']) && $r['results']['blocks']['count'] !== null
                    ? num($r['results']['blocks']['count'], 0) : 'غير مكتمل — مدخلات ناقصة',
            ]);
            $materials = $r['results']['materials'] ?? [];
            if (is_array($materials) && $materials !== []) {
                $rows = [];
                foreach ($materials as $m) {
                    $rows[] = [
                        e($m['name'] ?? 'مادة'),
                        e(($m['quantity'] ?? null) === null ? 'غير مكتمل' : num($m['quantity'], 3) . ' ' . ($m['unit'] ?? '')),
                        e($m['basis_label'] ?? ''),
                        e($m['notes'] ?? ''),
                    ];
                }
                $h .= '<h3>تقدير مواد بمعاملات أدخلها المستخدم</h3>'
                    . $this->table(['المادة', 'الكمية التقديرية', 'أساس الحساب', 'ملاحظات'], $rows);
            }
        }

        $h .= '<h2>جدول الكميات BOQ</h2>';
        if ($r['boq_items'] === []) {
            $h .= '<p class="muted">لا بنود BOQ بعد. ولّدها من صفحة الحسابات أو أضف بنوداً يدوية موثقة.</p>';
        } else {
            $rows = [];
            foreach ($r['boq_items'] as $item) {
                $rows[] = [
                    e($item['name']),
                    e(CostCalculator::CATEGORIES[(string) $item['category']] ?? $item['category']),
                    e($item['stage_name'] ?? '—'),
                    e($item['quantity'] === null ? 'غير مكتمل' : num($item['quantity'], 3) . ' ' . $item['unit']),
                    e($item['unit_price'] === null ? 'لا سعر' : money($item['unit_price'], (string) $item['currency'])),
                    e($item['total_amount'] === null ? '—' : money($item['total_amount'], (string) $item['currency'])),
                    e($item['converted_amount'] === null ? '—' : money($item['converted_amount'], $base)),
                ];
            }
            $rows[] = ['<b>الإجمالي المحول</b>', '', '', '', '', '', '<b>' . e(money($cost['total_converted'], $base)) . '</b>'];
            $h .= $this->table(['البند', 'التصنيف', 'المرحلة', 'الكمية', 'سعر الوحدة', 'الإجمالي', 'محولاً للأساسية'], $rows);
            $h .= '<p class="muted">' . e($cost['formula']) . '</p>';
        }

        $h .= '<h2>تقدم مراحل البناء</h2>';
        if ($r['stages'] === []) {
            $h .= '<p class="muted">لا مراحل مسجلة.</p>';
        } else {
            $rows = [];
            foreach ($r['stages'] as $stage) {
                $rows[] = [
                    e($stage['name']),
                    e(\App\Models\Finance::STAGE_STATUSES[(string) $stage['status']] ?? $stage['status']),
                    e(num($stage['progress_percent'], 1) . '%'),
                    e(money($stage['converted_budget_amount'] ?? 0, $base)),
                    e(money($stage['actual_amount'] ?? 0, $base)),
                ];
            }
            $h .= $this->table(['المرحلة', 'الحالة', 'الإنجاز', 'الميزانية', 'التكلفة الفعلية'], $rows);
        }

        $h .= '<h2>الميزانية والمصروفات الفعلية</h2>';
        if ($r['budgets'] !== []) {
            $rows = [];
            foreach ($r['budgets'] as $budget) {
                $rows[] = [e($budget['name']), e(money($budget['amount'], (string) $budget['currency'])), e(money($budget['converted_amount'], $base))];
            }
            $h .= '<h3>بنود الميزانية</h3>' . $this->table(['البند', 'المبلغ', 'محولاً للأساسية'], $rows);
        }
        if ($r['expenses'] === []) {
            $h .= '<p class="muted">لا مصروفات مسجلة بعد.</p>';
        } else {
            $rows = [];
            foreach (array_slice($r['expenses'], 0, 60) as $expense) {
                $rows[] = [
                    e($expense['expense_date']), e($expense['title']), e($expense['stage_name'] ?? '—'),
                    e(money($expense['amount'], (string) $expense['currency'])),
                    e(money($expense['converted_amount'], $base)),
                ];
            }
            $h .= '<h3>المصروفات' . (count($r['expenses']) > 60 ? ' (أحدث 60)' : '') . '</h3>'
                . $this->table(['التاريخ', 'العنوان', 'المرحلة', 'المبلغ', 'محولاً للأساسية'], $rows);
        }

        $h .= '<div class="warn"><b>تنبيه مسؤولية هندسية:</b> ' . e($r['disclaimer']) . '</div>';
        $h .= '</div>';
        return $h;
    }

    /** @param array<string,string> $pairs */
    private function kvTable(array $pairs): string
    {
        $rows = [];
        foreach ($pairs as $label => $value) {
            $rows[] = ['<b>' . e($label) . '</b>', e($value)];
        }
        return $this->table(['البند', 'القيمة'], $rows);
    }

    /**
     * @param array<int,string> $headers pre-escaped
     * @param array<int,array<int,string>> $rows pre-escaped cell HTML
     */
    private function table(array $headers, array $rows): string
    {
        $h = '<table><thead><tr>';
        foreach ($headers as $header) {
            $h .= '<th>' . $header . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $h .= '<tr>';
            foreach ($row as $cell) {
                $h .= '<td>' . $cell . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }
}
