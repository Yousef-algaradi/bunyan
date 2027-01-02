<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\ActivityLog;
use App\Models\Boq;
use App\Models\Finance;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use App\Services\DocumentService;
use App\Services\ExcelExportService;
use App\Services\PdfReportService;
use App\Services\ProjectService;
use App\Services\ReportDataService;
use InvalidArgumentException;
use PDO;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

final class Phase5ReportsTest extends TestCase
{
    private PDO $pdo;
    private array $admin;
    private array $owner;
    private int $projectId;
    private string $tmpDir;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $auth = new AuthService(new User($this->pdo), new ActivityLog($this->pdo));
        $this->admin = $auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $this->owner = $auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $projectService = new ProjectService($this->pdo, new Project($this->pdo), new Finance($this->pdo));
        $this->projectId = $projectService->create($this->owner, [
            'name' => 'بيت التقارير', 'location' => 'صنعاء', 'land_length' => '20', 'land_width' => '15',
            'floors_count' => '2', 'base_currency' => 'YER', 'budget_amount' => '1000000',
        ]);
        $this->tmpDir = sys_get_temp_dir() . '/bunyan-phase5-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0775, true);
        $this->seedMoney();
    }

    protected function tearDown(): void
    {
        Database::reset();
        foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tmpDir);
    }

    private function seedMoney(): void
    {
        $finance = new Finance($this->pdo);
        $stages = $finance->stages($this->projectId);
        $stageId = (int) $stages[0]['id'];
        $finance->createBudget([
            'project_id' => $this->projectId, 'name' => 'ميزانية البناء', 'amount' => 1000000, 'currency' => 'YER',
            'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1, 'converted_amount' => 1000000,
            'base_currency' => 'YER', 'notes' => null, 'created_by' => (int) $this->owner['id'],
        ]);
        $finance->createExpense([
            'project_id' => $this->projectId, 'stage_id' => $stageId, 'budget_id' => null, 'purchase_id' => null,
            'title' => 'أجور حفر', 'category' => 'عمالة', 'amount' => 50000, 'currency' => 'YER',
            'expense_date' => '2026-12-15', 'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1,
            'converted_amount' => 50000, 'base_currency' => 'YER', 'notes' => null,
            'created_by' => (int) $this->owner['id'],
        ]);
        $materials = new Material($this->pdo);
        $materialId = $materials->createMaterial(null, 'بلوك خرساني', 'حبة', null);
        $materials->addPrice($materialId, null, 500, 'YER', '2026-12-01', null, (int) $this->owner['id']);
        $finance->createPurchase([
            'project_id' => $this->projectId, 'stage_id' => $stageId, 'supplier_id' => null,
            'material_id' => $materialId, 'title' => 'شراء بلوك', 'quantity' => 1000, 'unit_price' => 500,
            'total_amount' => 500000, 'currency' => 'YER', 'purchase_date' => '2026-12-16',
            'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1, 'converted_amount' => 500000,
            'base_currency' => 'YER', 'notes' => null, 'created_by' => (int) $this->owner['id'],
        ]);
        (new Boq($this->pdo))->createItem([
            'project_id' => $this->projectId, 'plan_id' => null, 'calculation_run_id' => null,
            'stage_id' => $stageId, 'material_id' => $materialId, 'category' => 'materials',
            'name' => 'بلوك خرساني للجدران', 'description' => 'تقديري', 'unit' => 'حبة',
            'quantity' => 627, 'unit_price' => 500, 'currency' => 'YER', 'total_amount' => 313500,
            'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1, 'converted_amount' => 313500,
            'base_currency' => 'YER', 'calculation_method' => 'مساحة صافية ÷ مساحة البلوكة مع الفواصل',
            'assumptions' => 'هدر 5%', 'source' => 'manual', 'is_modified' => 0, 'sort_order' => 1,
            'created_by' => (int) $this->owner['id'],
        ]);
    }

    /** @return array<string,mixed> */
    private function project(): array
    {
        $project = (new Project($this->pdo))->find($this->projectId);
        self::assertIsArray($project);
        return $project;
    }

    public function testPhase5PermissionsAreSeededByRole(): void
    {
        $authz = new AuthorizationService($this->pdo);
        $ownerPerms = $authz->permissionsForUser((int) $this->owner['id']);
        foreach (['reports.view', 'analytics.view', 'documents.view', 'documents.manage'] as $permission) {
            self::assertContains($permission, $ownerPerms);
        }
        self::assertNotContains('activity.view', $ownerPerms);
        self::assertContains('activity.view', $authz->permissionsForUser((int) $this->admin['id']));
    }

    public function testPdfReportIsArabicRtlWithRealData(): void
    {
        $report = (new ReportDataService($this->pdo))->projectReport($this->project());
        self::assertSame(1000000.0, $report['finance']['planned']);
        self::assertSame(50000.0, $report['finance']['actual']);
        self::assertSame(313500.0, $report['cost']['total_converted']);

        $binary = (new PdfReportService())->projectPdf($report);
        self::assertStringStartsWith('%PDF', $binary);
        self::assertGreaterThan(15000, strlen($binary));

        $pdftotext = trim((string) shell_exec('command -v pdftotext'));
        if ($pdftotext === '') {
            self::markTestSkipped('pdftotext غير متاح لاستخراج نص PDF');
        }
        $file = $this->tmpDir . '/report.pdf';
        file_put_contents($file, $binary);
        $text = (string) shell_exec('pdftotext ' . escapeshellarg($file) . ' - 2>/dev/null');
        // Correct OTL shaping extracts as Arabic presentation forms; fold
        // them back to base letters before comparing (python3 when present).
        $python = trim((string) shell_exec('command -v python3'));
        if ($python !== '') {
            file_put_contents($file . '.txt', $text);
            $normalized = (string) shell_exec(
                $python . ' -c ' . escapeshellarg(
                    'import sys,unicodedata;'
                    . 'sys.stdout.write(unicodedata.normalize("NFKC",sys.stdin.read()))'
                ) . ' < ' . escapeshellarg($file . '.txt') . ' 2>/dev/null'
            );
            if ($normalized !== '') {
                $text = $normalized;
            }
        }
        $text = str_replace(["\u{200e}", "\u{200f}", "\u{202a}", "\u{202b}", "\u{202c}"], '', $text);
        // Ligature folding may insert spaces inside words; compare skeletons.
        $skeleton = (string) preg_replace('/\s+/u', '', $text);
        foreach (['تقريرمشروع', 'بيتالتقارير', 'جدولالكميات', 'بلوكخرساني', 'مهندسمدنيمختص'] as $needle) {
            self::assertStringContainsString($needle, $skeleton);
        }
        $info = (string) shell_exec('pdfinfo ' . escapeshellarg($file) . ' 2>/dev/null');
        self::assertMatchesRegularExpression('/Pages:\s+[1-9]/', $info);
    }

    public function testExcelExportsContainReadableNumbers(): void
    {
        $reports = new ReportDataService($this->pdo);
        $report = $reports->projectReport($this->project());
        $materials = $reports->materialsExport();
        $exporter = new ExcelExportService();

        foreach (array_keys(ExcelExportService::TYPES) as $type) {
            $binary = $exporter->export($type, $report, $materials);
            self::assertStringStartsWith('PK', $binary, $type);
            $file = $this->tmpDir . '/' . $type . '.xlsx';
            file_put_contents($file, $binary);
            $book = IOFactory::load($file);
            self::assertGreaterThanOrEqual(1, $book->getSheetCount(), $type);
            self::assertTrue($book->getSheet(0)->getRightToLeft(), $type . ' RTL');
            $book->disconnectWorksheets();
        }

        // BOQ total is a real number cell, not text.
        $file = $this->tmpDir . '/boq-check.xlsx';
        file_put_contents($file, $exporter->export('boq', $report, $materials));
        $book = IOFactory::load($file);
        $sheet = $book->getSheetByName('BOQ');
        self::assertNotNull($sheet);
        $found = false;
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if (is_numeric($cell->getValue()) && abs((float) $cell->getValue() - 313500.0) < 0.01) {
                    $found = true;
                }
            }
        }
        self::assertTrue($found, 'إجمالي BOQ الرقمي موجود في Excel');
        $book->disconnectWorksheets();
    }

    public function testAnalyticsNeverMergesCurrencies(): void
    {
        $projectService = new ProjectService($this->pdo, new Project($this->pdo), new Finance($this->pdo));
        $sarId = $projectService->create($this->owner, [
            'name' => 'مشروع بالسعودي', 'floors_count' => '1',
            'base_currency' => 'SAR', 'budget_amount' => '200000',
        ]);
        $finance = new Finance($this->pdo);
        $finance->createExpense([
            'project_id' => $sarId, 'stage_id' => null, 'budget_id' => null, 'purchase_id' => null,
            'title' => 'مصروف سعودي', 'category' => 'مواد', 'amount' => 10000, 'currency' => 'SAR',
            'expense_date' => '2026-12-20', 'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1,
            'converted_amount' => 10000, 'base_currency' => 'SAR', 'notes' => null,
            'created_by' => (int) $this->owner['id'],
        ]);

        $projects = (new Project($this->pdo))->listAccessible(
            $this->owner + ['roles' => ['project_owner'], 'permissions' => []]
        );
        $charts = (new AnalyticsService($this->pdo))->charts($projects);
        self::assertArrayHasKey('YER', $charts['budget_vs_actual']);
        self::assertArrayHasKey('SAR', $charts['budget_vs_actual']);
        self::assertSame(50000.0, $charts['budget_vs_actual']['YER']['actual']);
        self::assertSame(10000.0, $charts['budget_vs_actual']['SAR']['actual']);
        self::assertSame(50000.0, $charts['monthly_spending']['YER']['2026-12']);
        self::assertSame(10000.0, $charts['monthly_spending']['SAR']['2026-12']);
        self::assertNotSame([], $charts['top_materials']);
        self::assertStringContainsString('بلوك خرساني', $charts['top_materials'][0]['label']);
        self::assertSame(500000.0, $charts['top_materials'][0]['total']);
        self::assertNotSame([], $charts['by_status']);
        self::assertNotSame([], $charts['stage_costs']);
    }

    public function testDocumentUploadValidationAndRandomStorage(): void
    {
        $documents = new ProjectDocument($this->pdo);
        $service = new DocumentService($documents, $this->tmpDir);

        // Valid 1x1 PNG.
        $png = $this->tmpDir . '/upload-src.png';
        file_put_contents($png, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII='
        ));
        $id = $service->store($this->projectId, (int) $this->owner['id'], 'image', 'صورة الموقع', null, [
            'error' => UPLOAD_ERR_OK, 'tmp_name' => $png, 'name' => 'site photo.png', 'size' => filesize($png),
        ]);
        $doc = $documents->find($id);
        self::assertIsArray($doc);
        self::assertNotSame('site photo.png', $doc['stored_name']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', (string) $doc['stored_name']);
        self::assertSame('image/png', $doc['mime_type']);
        self::assertSame(64, strlen((string) $doc['sha256']));
        $path = $service->pathFor($doc);
        self::assertNotNull($path);
        self::assertFileExists($path);

        // Executable extension is refused outright.
        $php = $this->tmpDir . '/evil.php';
        file_put_contents($php, '<?php echo 1;');
        try {
            $service->store($this->projectId, (int) $this->owner['id'], 'document', 'x', null, [
                'error' => UPLOAD_ERR_OK, 'tmp_name' => $php, 'name' => 'evil.php', 'size' => filesize($php),
            ]);
            self::fail('كان يجب رفض ملف PHP');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('غير مسموح', $e->getMessage());
        }

        // A script renamed to .png fails the content check.
        $fake = $this->tmpDir . '/fake.png';
        file_put_contents($fake, '<?php system($_GET["c"]);');
        try {
            $service->store($this->projectId, (int) $this->owner['id'], 'image', 'x', null, [
                'error' => UPLOAD_ERR_OK, 'tmp_name' => $fake, 'name' => 'fake.png', 'size' => filesize($fake),
            ]);
            self::fail('كان يجب رفض الصورة المزيفة');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('لا يطابق', $e->getMessage());
        }

        // Oversize file is refused before storage.
        $big = $this->tmpDir . '/big.pdf';
        $handle = fopen($big, 'wb');
        fseek($handle, DocumentService::MAX_BYTES + 1);
        fwrite($handle, 'x');
        fclose($handle);
        try {
            $service->validate(['error' => UPLOAD_ERR_OK, 'tmp_name' => $big, 'name' => 'big.pdf']);
            self::fail('كان يجب رفض الملف الكبير');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('الحد الأقصى', $e->getMessage());
        }

        $service->delete($doc);
        self::assertNull($documents->find($id));
        self::assertFileDoesNotExist((string) $path);
    }

    public function testActivityLogCoversReportsAndDocuments(): void
    {
        $log = new ActivityLog($this->pdo);
        $log->record((int) $this->owner['id'], 'report.pdf', 'project', $this->projectId);
        $log->record((int) $this->owner['id'], 'report.excel', 'project', $this->projectId, ['type' => 'boq']);
        $log->record((int) $this->owner['id'], 'document.uploaded', 'project_document', 1, ['project_id' => $this->projectId]);

        $reports = $log->listPaged(50, 0, 'report.');
        self::assertSame(2, $reports['total']);
        self::assertSame('إنشاء تقرير PDF', ActivityLog::label('report.pdf'));
        $all = $log->listPaged(5, 0, '');
        self::assertGreaterThanOrEqual(3, $all['total']);
        self::assertCount(5, $all['rows']);
    }
}
