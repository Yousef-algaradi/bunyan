<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Project;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel exports via PhpSpreadsheet. Sheets are RTL, headers use the BUNYAN
 * identity, amounts are real numbers (not text) so they can be summed.
 */
final class ExcelExportService
{
    public const TYPES = [
        'summary' => 'ملخص المشروع',
        'boq' => 'جدول الكميات BOQ',
        'materials' => 'المواد والأسعار',
        'expenses' => 'المصروفات والمشتريات',
        'budget' => 'الميزانية والمراحل',
    ];

    /** @param array<string,mixed> $report @param array<string,mixed> $materialsExport */
    public function export(string $type, array $report, array $materialsExport): string
    {
        $book = new Spreadsheet();
        $book->getProperties()
            ->setCreator('BUNYAN | بُنيان')
            ->setTitle((self::TYPES[$type] ?? 'تقرير') . ' — ' . (string) $report['project']['name']);
        $book->removeSheetByIndex(0);

        match ($type) {
            'boq' => $this->boqSheet($book, $report),
            'materials' => $this->materialsSheets($book, $materialsExport),
            'expenses' => $this->expensesSheets($book, $report),
            'budget' => $this->budgetSheets($book, $report),
            default => $this->summarySheets($book, $report, $materialsExport),
        };

        $book->setActiveSheetIndex(0);
        $writer = new Xlsx($book);
        $stream = fopen('php://temp', 'r+b');
        $writer->save($stream);
        rewind($stream);
        $binary = (string) stream_get_contents($stream);
        fclose($stream);
        $book->disconnectWorksheets();
        return $binary;
    }

    private function sheet(Spreadsheet $book, string $title): Worksheet
    {
        $sheet = $book->createSheet();
        $sheet->setTitle(mb_substr($title, 0, 31));
        $sheet->setRightToLeft(true);
        $sheet->getDefaultRowDimension()->setRowHeight(20);
        return $sheet;
    }

    /**
     * @param array<int,string> $headers
     * @param array<int,array<int,mixed>> $rows
     * @param array<int,int> $widths
     */
    private function table(Worksheet $sheet, string $title, array $headers, array $rows, array $widths = []): void
    {
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('183D32');
        $sheet->mergeCells('A1:' . $this->col(count($headers)) . '1');
        foreach ($headers as $i => $header) {
            $cell = $this->col($i + 1) . '2';
            $sheet->setCellValue($cell, $header);
            $style = $sheet->getStyle($cell);
            $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('183D32');
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
            $sheet->getColumnDimension($this->col($i + 1))->setWidth($widths[$i] ?? 18);
        }
        $sheet->freezePane('A3');
        $r = 3;
        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $value) {
                $cell = $this->col($i + 1) . $r;
                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValue($cell, $value);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.00');
                } else {
                    $sheet->setCellValueExplicit($cell, (string) ($value ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $sheet->getStyle($cell)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            }
            $r++;
        }
        if ($rows === []) {
            $sheet->setCellValue('A3', 'لا بيانات مسجلة بعد.');
            $sheet->getStyle('A3')->getFont()->getColor()->setRGB('777D78');
        }
    }

    private function col(int $index): string
    {
        $letters = '';
        while ($index > 0) {
            $index--;
            $letters = chr(65 + ($index % 26)) . $letters;
            $index = intdiv($index, 26);
        }
        return $letters;
    }

    /** @param array<string,mixed> $r */
    private function boqSheet(Spreadsheet $book, array $r): void
    {
        $base = (string) $r['project']['base_currency'];
        $rows = [];
        foreach ($r['boq_items'] as $item) {
            $rows[] = [
                (string) $item['name'],
                (string) ($item['description'] ?? ''),
                CostCalculator::CATEGORIES[(string) $item['category']] ?? (string) $item['category'],
                (string) ($item['stage_name'] ?? ''),
                (string) ($item['material_name'] ?? ''),
                (string) $item['unit'],
                $item['quantity'] === null ? 'غير مكتمل' : (float) $item['quantity'],
                $item['unit_price'] === null ? 'لا سعر' : (float) $item['unit_price'],
                (string) $item['currency'],
                $item['total_amount'] === null ? '' : (float) $item['total_amount'],
                $item['converted_amount'] === null ? '' : (float) $item['converted_amount'],
                $base,
                (string) ($item['calculation_method'] ?? ''),
                (string) ($item['assumptions'] ?? ''),
            ];
        }
        $rows[] = ['الإجمالي المحول للعملة الأساسية', '', '', '', '', '', '', '', '', '', (float) $r['cost']['total_converted'], $base, '', ''];
        $this->table(
            $this->sheet($book, 'BOQ'),
            'جدول الكميات — ' . $r['project']['name'] . ' (' . $r['generated_at'] . ')',
            ['البند', 'الوصف', 'التصنيف', 'المرحلة', 'المادة', 'الوحدة', 'الكمية', 'سعر الوحدة', 'العملة', 'الإجمالي', 'محولاً للأساسية', 'الأساسية', 'طريقة الحساب', 'الافتراضات'],
            $rows,
            [30, 30, 14, 18, 20, 10, 14, 14, 10, 16, 16, 10, 34, 34]
        );
    }

    /** @param array<string,mixed> $data */
    private function materialsSheets(Spreadsheet $book, array $data): void
    {
        $rows = [];
        foreach ($data['materials'] as $m) {
            $rows[] = [
                (string) $m['name'], (string) ($m['category_name'] ?? ''), (string) $m['unit'],
                $m['latest_price'] === null ? 'لا سعر مسجل' : (float) $m['latest_price'],
                (string) ($m['latest_currency'] ?? ''), (string) ($m['latest_price_date'] ?? ''),
                ((int) $m['is_active'] === 1) ? 'نشطة' : 'موقوفة',
            ];
        }
        $this->table(
            $this->sheet($book, 'المواد'),
            'مواد البناء وآخر أسعارها المسجلة',
            ['المادة', 'التصنيف', 'الوحدة', 'آخر سعر', 'العملة', 'تاريخ السعر', 'الحالة'],
            $rows,
            [32, 22, 14, 16, 10, 16, 12]
        );
        $history = [];
        foreach ($data['history'] as $price) {
            $history[] = [
                (string) $price['material_name'], (string) $price['unit'], (float) $price['price'],
                (string) $price['currency'], (string) ($price['supplier_name'] ?? ''),
                (string) $price['price_date'], (string) ($price['notes'] ?? ''),
            ];
        }
        $this->table(
            $this->sheet($book, 'سجل الأسعار'),
            'سجل أسعار المواد التاريخي',
            ['المادة', 'الوحدة', 'السعر', 'العملة', 'المورد', 'تاريخ السعر', 'ملاحظات'],
            $history,
            [32, 14, 16, 10, 26, 16, 30]
        );
    }

    /** @param array<string,mixed> $r */
    private function expensesSheets(Spreadsheet $book, array $r): void
    {
        $base = (string) $r['project']['base_currency'];
        $rows = [];
        foreach ($r['expenses'] as $e) {
            $rows[] = [
                (string) $e['expense_date'], (string) $e['title'], (string) ($e['category'] ?? ''),
                (string) ($e['stage_name'] ?? ''), (string) ($e['budget_name'] ?? ''),
                (float) $e['amount'], (string) $e['currency'],
                $e['exchange_rate_snapshot'] === null ? '' : (float) $e['exchange_rate_snapshot'],
                (float) $e['converted_amount'], $base, (string) ($e['notes'] ?? ''),
            ];
        }
        $this->table(
            $this->sheet($book, 'المصروفات'),
            'مصروفات — ' . $r['project']['name'],
            ['التاريخ', 'العنوان', 'التصنيف', 'المرحلة', 'بند الميزانية', 'المبلغ', 'العملة', 'سعر الصرف المحفوظ', 'محولاً للأساسية', 'الأساسية', 'ملاحظات'],
            $rows,
            [14, 34, 16, 20, 20, 16, 10, 18, 16, 10, 30]
        );
        $purchases = [];
        foreach ($r['purchases'] as $pu) {
            $purchases[] = [
                (string) $pu['purchase_date'], (string) $pu['title'], (string) ($pu['material_name'] ?? ''),
                (string) ($pu['supplier_name'] ?? ''), (string) ($pu['stage_name'] ?? ''),
                (float) $pu['quantity'], (float) $pu['unit_price'], (float) $pu['total_amount'],
                (string) $pu['currency'], (float) $pu['converted_amount'], $base,
            ];
        }
        $this->table(
            $this->sheet($book, 'المشتريات'),
            'مشتريات — ' . $r['project']['name'],
            ['التاريخ', 'العنوان', 'المادة', 'المورد', 'المرحلة', 'الكمية', 'سعر الوحدة', 'الإجمالي', 'العملة', 'محولاً للأساسية', 'الأساسية'],
            $purchases,
            [14, 34, 24, 24, 20, 14, 14, 16, 10, 16, 10]
        );
    }

    /** @param array<string,mixed> $r */
    private function budgetSheets(Spreadsheet $book, array $r): void
    {
        $base = (string) $r['project']['base_currency'];
        $f = $r['finance'];
        $this->table(
            $this->sheet($book, 'ملخص الميزانية'),
            'ميزانية — ' . $r['project']['name'] . ' (' . $base . ')',
            ['البند', 'المبلغ (' . $base . ')'],
            [
                ['الميزانية المخططة', (float) $f['planned']],
                ['المصروفات الفعلية', (float) $f['actual']],
                ['المتبقي', (float) $f['remaining']],
                ['نسبة الصرف %', $f['spent_percent'] === null ? 'لا ميزانية مخططة' : (float) $f['spent_percent']],
                ['التكلفة التقديرية BOQ', (float) $r['cost']['total_converted']],
                ['نسبة إنجاز المراحل %', (float) $f['progress']],
            ],
            [36, 22]
        );
        $budgets = [];
        foreach ($r['budgets'] as $b) {
            $budgets[] = [
                (string) $b['name'], (float) $b['amount'], (string) $b['currency'],
                $b['exchange_rate_snapshot'] === null ? '' : (float) $b['exchange_rate_snapshot'],
                (float) $b['converted_amount'], $base, (string) ($b['notes'] ?? ''),
            ];
        }
        $this->table(
            $this->sheet($book, 'بنود الميزانية'),
            'بنود الميزانية — ' . $r['project']['name'],
            ['البند', 'المبلغ', 'العملة', 'سعر الصرف المحفوظ', 'محولاً للأساسية', 'الأساسية', 'ملاحظات'],
            $budgets,
            [34, 16, 10, 18, 16, 10, 30]
        );
        $stages = [];
        foreach ($r['stages'] as $s) {
            $stages[] = [
                (string) $s['name'],
                \App\Models\Finance::STAGE_STATUSES[(string) $s['status']] ?? (string) $s['status'],
                (float) $s['progress_percent'],
                (float) ($s['converted_budget_amount'] ?? 0),
                (float) ($s['actual_amount'] ?? 0),
                $base,
                (string) ($s['start_date'] ?? ''), (string) ($s['end_date'] ?? ''),
            ];
        }
        $this->table(
            $this->sheet($book, 'مراحل البناء'),
            'مراحل البناء وتقدمها — ' . $r['project']['name'],
            ['المرحلة', 'الحالة', 'الإنجاز %', 'الميزانية', 'التكلفة الفعلية', 'العملة', 'البداية', 'النهاية'],
            $stages,
            [28, 18, 12, 16, 16, 10, 14, 14]
        );
    }

    /** @param array<string,mixed> $r @param array<string,mixed> $materialsExport */
    private function summarySheets(Spreadsheet $book, array $r, array $materialsExport): void
    {
        $p = $r['project'];
        $base = (string) $p['base_currency'];
        $f = $r['finance'];
        $this->table(
            $this->sheet($book, 'ملخص المشروع'),
            'ملخص مشروع ' . $p['name'] . ' — ' . $r['generated_at'],
            ['البند', 'القيمة'],
            [
                ['اسم المشروع', (string) $p['name']],
                ['الحالة', Project::STATUSES[(string) $p['status']] ?? (string) $p['status']],
                ['موقع البناء', (string) ($p['location'] ?? '')],
                ['المالك', (string) ($p['owner_name'] ?? '')],
                ['المهندس المسند', (string) ($p['engineer_name'] ?? '')],
                ['مساحة الأرض (م²)', $p['land_area'] === null ? '' : (float) $p['land_area']],
                ['عدد الطوابق', (int) $p['floors_count']],
                ['مساحة البناء (م²)', $p['building_area'] === null ? '' : (float) $p['building_area']],
                ['تاريخ البداية', (string) ($p['start_date'] ?? '')],
                ['تاريخ النهاية المتوقع', (string) ($p['expected_end_date'] ?? '')],
                ['العملة الأساسية', $base],
                ['الميزانية المخططة', (float) $f['planned']],
                ['المصروفات الفعلية', (float) $f['actual']],
                ['المتبقي', (float) $f['remaining']],
                ['التكلفة التقديرية BOQ', (float) $r['cost']['total_converted']],
                ['نسبة إنجاز المراحل %', (float) $f['progress']],
                ['عدد المخططات', count($r['plans'])],
                ['عدد المستندات', (int) $r['documents_count']],
                ['تنبيه', $r['disclaimer']],
            ],
            [36, 70]
        );
        $this->boqSheet($book, $r);
        $this->budgetSheets($book, $r);
        $this->expensesSheets($book, $r);
        $this->materialsSheets($book, $materialsExport);
    }
}
