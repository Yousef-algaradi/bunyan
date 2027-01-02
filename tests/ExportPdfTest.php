<?php
declare(strict_types=1);

namespace Tests;

use App\Services\BuilderPlanPdfService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Export regression: Arabic shaping in mPDF needs OTL font data and a
 * cache directory that older builds never polluted; the builder plan PDF
 * must generate, keep floors on separate pages, and aggregate the many
 * zero-price small-furniture lines into one honest row.
 */
final class ExportPdfTest extends TestCase
{
    public function testPdfServicesUseOtlShapingAndVersionedCache(): void
    {
        foreach (['BuilderPlanPdfService', 'PdfReportService'] as $service) {
            $source = (string) file_get_contents(
                dirname(__DIR__) . '/app/Services/' . $service . '.php'
            );
            self::assertStringContainsString("'useOTL' => 0xFF", $source, $service);
            self::assertStringContainsString('mpdf-tmp-otl', $source, $service);
        }
    }

    public function testBuilderPlanPdfGeneratesWithBrandAndPages(): void
    {
        $project = ['name' => 'بيت تجريبي', 'land_length' => 20, 'land_width' => 15, 'floors_count' => 2];
        $floor = static fn (string $name): array => [
            'name' => $name,
            'rooms' => [
                ['name' => 'مجلس', 'x' => 0, 'y' => 0, 'width' => 5.0, 'depth' => 4.0],
                ['name' => 'مطبخ', 'x' => 5, 'y' => 0, 'width' => 4.0, 'depth' => 4.0],
            ],
            'furniture' => [],
        ];
        $plan = ['floors' => [$floor('الطابق الأرضي'), $floor('الطابق الأول')]];
        $price = [
            'total' => 1000000, 'structure' => 500000, 'finishing' => 400000, 'furniture' => 100000,
            'updated_at' => '2027-01-01', 'source_summary' => 'مصدر تجريبي',
            'lines' => [
                ['label' => 'إسمنت', 'quantity' => 100, 'unit' => 'كيس', 'unit_price' => 4150, 'amount' => 415000],
                ['label' => 'قطع أثاث صغيرة — ضمن التشطيب', 'quantity' => 3, 'unit' => 'قطعة', 'unit_price' => 0, 'amount' => 0],
                ['label' => 'قطع أثاث صغيرة — ضمن التشطيب', 'quantity' => 2, 'unit' => 'قطعة', 'unit_price' => 0, 'amount' => 0],
            ],
        ];
        $pdf = (new BuilderPlanPdfService())->pdf($project, $plan, $price);
        self::assertStringStartsWith('%PDF', $pdf);
        self::assertGreaterThan(10000, strlen($pdf));

        $html = new ReflectionMethod(BuilderPlanPdfService::class, 'html');
        $html->setAccessible(true);
        $out = (string) $html->invoke(new BuilderPlanPdfService(), $project, $plan, $price);
        // Two floors + price section each start cleanly; zero lines aggregate.
        self::assertSame(2, substr_count($out, '<pagebreak />'));
        self::assertSame(1, substr_count($out, 'قطع أثاث صغيرة — ضمن التشطيب'));
        self::assertStringContainsString('5 قطعة', $out);
        self::assertStringContainsString('logo-icon.svg', $out);
        self::assertStringContainsString('حدود هندسية بصراحة', $out);
    }
}
