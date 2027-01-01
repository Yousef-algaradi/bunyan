<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Finance;
use App\Models\Material;
use App\Models\Project;
use App\Services\CurrencyService;
use App\Services\FinanceService;
use InvalidArgumentException;

final class FinanceController extends Controller
{
    private Project $projects;
    private Finance $finance;
    private CurrencyService $currency;
    private FinanceService $service;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->finance = new Finance($this->pdo);
        $this->currency = new CurrencyService($this->pdo);
        $this->service = new FinanceService($this->pdo, $this->finance, $this->currency);
    }

    public function index(): void
    {
        $user = $this->user('finance.view');
        $accessible = $this->projects->listAccessible($user);
        $projectId = (int) ($_GET['project_id'] ?? ($accessible[0]['id'] ?? 0));
        $project = null;
        foreach ($accessible as $candidate) {
            if ((int) $candidate['id'] === $projectId) {
                $project = $candidate;
                break;
            }
        }
        $materials = new Material($this->pdo);
        $this->render('finance/index', 'الإدارة المالية | بُنيان', '/finance', $user, [
            'accessibleProjects' => $accessible,
            'project' => $project,
            'summary' => $project !== null ? $this->service->summary($project) : null,
            'budgets' => $project !== null ? $this->finance->budgets((int) $project['id']) : [],
            'expenses' => $project !== null ? $this->finance->expenses((int) $project['id']) : [],
            'purchases' => $project !== null ? $this->finance->purchases((int) $project['id']) : [],
            'stages' => $project !== null ? $this->finance->stages((int) $project['id']) : [],
            'rates' => $this->currency->listRates(),
            'materialsList' => $materials->listMaterials(),
            'suppliers' => $materials->suppliers(),
            'canManage' => in_array('finance.manage', $user['permissions'] ?? [], true),
            'canRates' => in_array('exchange_rates.manage', $user['permissions'] ?? [], true),
            'budgetTemplates' => FinanceService::budgetTemplates(),
        ]);
    }

    public function store(): void
    {
        $action = (string) ($_POST['action'] ?? '');
        $permission = $action === 'rate_create' ? 'exchange_rates.manage' : 'finance.manage';
        $user = $this->user($permission);
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $back = '/finance' . ($projectId > 0 ? '?project_id=' . $projectId : '');
        $this->guardCsrf($back);
        try {
            if ($action === 'rate_create') {
                $id = $this->currency->createRate(
                    (string) ($_POST['from_currency'] ?? ''),
                    (string) ($_POST['to_currency'] ?? ''),
                    FinanceService::parseAmount($_POST['rate'] ?? 0, 'سعر التحويل'),
                    (string) ($_POST['effective_date'] ?? date('Y-m-d')),
                    (string) ($_POST['notes'] ?? ''),
                    (int) $user['id']
                );
                $this->activity->record((int) $user['id'], 'exchange_rate.created', 'exchange_rate', $id, [
                    'from' => (string) ($_POST['from_currency'] ?? ''), 'to' => (string) ($_POST['to_currency'] ?? ''),
                    'rate' => FinanceService::parseAmount($_POST['rate'] ?? 0, 'سعر التحويل'), 'effective_date' => (string) ($_POST['effective_date'] ?? ''),
                ]);
                $this->ok($back, 'تم تسجيل سعر الصرف. العمليات التاريخية السابقة لن تتغير.');
            }

            $project = $this->accessibleProject($user, $projectId);
            $base = (string) $project['base_currency'];
            switch ($action) {
                case 'budget_template_apply':
                case 'apply_template':
                    $result = $this->service->applyBudgetTemplate(
                        $projectId,
                        (string) ($_POST['template_key'] ?? ''),
                        $_POST['total_amount'] ?? '',
                        (string) ($_POST['currency'] ?? $base),
                        (int) $user['id']
                    );
                    $this->activity->record((int) $user['id'], 'budget.template_applied', 'project', $projectId, [
                        'project_id' => $projectId, 'template' => $result['template'],
                        'total' => $result['total'], 'currency' => $result['currency'],
                        'budgets_count' => count($result['budgets']),
                    ]);
                    $this->ok($back, 'تم تطبيق قالب الميزانية «' . $result['label'] . '» وإنشاء ' . count($result['budgets']) . ' ميزانيات مراحل بمجموع ' . number_format($result['total'], 2, '.', ',') . ' ' . $result['currency'] . '. يمكنك تعديل كل ميزانية أو حذفها كالمعتاد.');
                case 'budget_create':
                    $amount = $this->positiveAmount($_POST['amount'] ?? 0, 'مبلغ الميزانية');
                    $currency = CurrencyService::assertCurrency((string) ($_POST['currency'] ?? $base));
                    $date = CurrencyService::assertDate((string) ($_POST['budget_date'] ?? date('Y-m-d')), 'تاريخ الميزانية');
                    $conv = $this->currency->convert($amount, $currency, $base, $date);
                    $id = $this->finance->createBudget([
                        'project_id' => $projectId, 'name' => $this->requiredName(),
                        'amount' => $amount, 'currency' => $currency,
                        'exchange_rate_id' => $conv['exchange_rate_id'], 'exchange_rate_snapshot' => $conv['snapshot'],
                        'converted_amount' => $conv['converted'], 'base_currency' => $base,
                        'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null, 'created_by' => (int) $user['id'],
                    ]);
                    $this->activity->record((int) $user['id'], 'budget.created', 'budget', $id, ['project_id' => $projectId, 'converted' => $conv['converted'], 'base_currency' => $base, 'snapshot' => $conv['snapshot']]);
                    break;
                case 'budget_delete':
                    $id = $this->owned((int) ($_POST['id'] ?? 0), $this->finance->budgetProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    $this->finance->deleteBudget($id);
                    $this->activity->record((int) $user['id'], 'budget.deleted', 'budget', $id, ['project_id' => $projectId]);
                    break;
                case 'expense_create':
                    $amount = $this->positiveAmount($_POST['amount'] ?? 0, 'مبلغ المصروف');
                    $currency = CurrencyService::assertCurrency((string) ($_POST['currency'] ?? $base));
                    $date = CurrencyService::assertDate((string) ($_POST['expense_date'] ?? date('Y-m-d')), 'تاريخ المصروف');
                    $conv = $this->currency->convert($amount, $currency, $base, $date);
                    $stageId = $this->validStageId($projectId);
                    $budgetId = (int) ($_POST['budget_id'] ?? 0) ?: null;
                    if ($budgetId !== null && $this->finance->budgetProjectId($budgetId) !== $projectId) {
                        throw new InvalidArgumentException('الميزانية المختارة لا تخص هذا المشروع.');
                    }
                    $id = $this->finance->createExpense([
                        'project_id' => $projectId, 'stage_id' => $stageId, 'budget_id' => $budgetId, 'purchase_id' => null,
                        'title' => $this->requiredName('عنوان المصروف'), 'category' => trim((string) ($_POST['category'] ?? '')) ?: null,
                        'amount' => $amount, 'currency' => $currency, 'expense_date' => $date,
                        'exchange_rate_id' => $conv['exchange_rate_id'], 'exchange_rate_snapshot' => $conv['snapshot'],
                        'converted_amount' => $conv['converted'], 'base_currency' => $base,
                        'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null, 'created_by' => (int) $user['id'],
                    ]);
                    $this->activity->record((int) $user['id'], 'expense.created', 'expense', $id, ['project_id' => $projectId, 'converted' => $conv['converted'], 'base_currency' => $base, 'snapshot' => $conv['snapshot']]);
                    break;
                case 'expense_delete':
                    $id = $this->owned((int) ($_POST['id'] ?? 0), $this->finance->expenseProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    $this->finance->deleteExpense($id);
                    $this->activity->record((int) $user['id'], 'expense.deleted', 'expense', $id, ['project_id' => $projectId]);
                    break;
                case 'purchase_create':
                    $title = $this->requiredName('عنوان الشراء');
                    $id = $this->service->createPurchaseWithExpense($project, [
                        'stage_id' => $this->validStageId($projectId),
                        'supplier_id' => (int) ($_POST['supplier_id'] ?? 0) ?: null,
                        'material_id' => (int) ($_POST['material_id'] ?? 0) ?: null,
                        'budget_id' => (int) ($_POST['budget_id'] ?? 0) ?: null,
                        'title' => $title,
                        'quantity' => $_POST['quantity'] ?? 0,
                        'unit_price' => $_POST['unit_price'] ?? 0,
                        'currency' => (string) ($_POST['currency'] ?? $base),
                        'purchase_date' => (string) ($_POST['purchase_date'] ?? date('Y-m-d')),
                        'notes' => (string) ($_POST['notes'] ?? ''),
                    ], (int) $user['id']);
                    $this->activity->record((int) $user['id'], 'purchase.created', 'purchase', $id, ['project_id' => $projectId]);
                    $this->ok($back, 'تم تسجيل الشراء وإنشاء المصروف المرتبط به في عملية واحدة.');
                case 'purchase_delete':
                    $id = $this->owned((int) ($_POST['id'] ?? 0), $this->finance->purchaseProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    $this->finance->deletePurchase($id);
                    $this->activity->record((int) $user['id'], 'purchase.deleted', 'purchase', $id, ['project_id' => $projectId]);
                    break;
                case 'stage_create':
                case 'stage_update':
                    $data = $this->stageInput($project);
                    if ($action === 'stage_create') {
                        $data['project_id'] = $projectId;
                        $id = $this->finance->createStage($data);
                        $this->activity->record((int) $user['id'], 'project_stage.created', 'project_stage', $id, ['project_id' => $projectId]);
                    } else {
                        $id = $this->owned((int) ($_POST['id'] ?? 0), $this->finance->stageProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                        unset($data['project_id']);
                        $this->finance->updateStage($id, $data);
                        $this->activity->record((int) $user['id'], 'project_stage.updated', 'project_stage', $id, ['project_id' => $projectId]);
                    }
                    break;
                case 'stage_delete':
                    $id = $this->owned((int) ($_POST['id'] ?? 0), $this->finance->stageProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    $this->finance->deleteStage($id);
                    $this->activity->record((int) $user['id'], 'project_stage.deleted', 'project_stage', $id, ['project_id' => $projectId]);
                    break;
                default:
                    throw new InvalidArgumentException('عملية غير معروفة.');
            }
            $this->ok($back, 'تم الحفظ بنجاح.');
        } catch (\Throwable $e) {
            $this->fail($back, $e, 'تعذر تنفيذ العملية المالية الآن.');
        }
    }

    /** @return array<string,mixed> */
    private function stageInput(array $project): array
    {
        $status = (string) ($_POST['status'] ?? 'not_started');
        if (!isset(Finance::STAGE_STATUSES[$status])) {
            throw new InvalidArgumentException('حالة مرحلة غير صالحة.');
        }
        $progress = FinanceService::parseAmount($_POST['progress_percent'] ?? 0, 'نسبة الإنجاز');
        if ($progress < 0 || $progress > 100) {
            throw new InvalidArgumentException('نسبة الإنجاز يجب أن تكون بين 0 و100.');
        }
        if ($status === 'completed') {
            $progress = 100.0;
        }
        $budget = FinanceService::parseAmount($_POST['budget_amount'] ?? 0, 'ميزانية المرحلة');
        if ($budget < 0) {
            throw new InvalidArgumentException('ميزانية المرحلة لا يمكن أن تكون سالبة.');
        }
        $currency = CurrencyService::assertCurrency((string) ($_POST['currency'] ?? $project['base_currency']));
        $date = CurrencyService::assertDate((string) ($_POST['budget_date'] ?? date('Y-m-d')), 'تاريخ ميزانية المرحلة');
        $conv = $budget > 0
            ? $this->currency->convert($budget, $currency, (string) $project['base_currency'], $date)
            : ['converted' => 0.0, 'snapshot' => $currency === (string) $project['base_currency'] ? 1.0 : null, 'exchange_rate_id' => null];
        $start = ($_POST['start_date'] ?? '') === '' ? null : CurrencyService::assertDate((string) $_POST['start_date'], 'تاريخ بداية المرحلة');
        $end = ($_POST['end_date'] ?? '') === '' ? null : CurrencyService::assertDate((string) $_POST['end_date'], 'تاريخ نهاية المرحلة');
        if ($start !== null && $end !== null && $end < $start) {
            throw new InvalidArgumentException('تاريخ نهاية المرحلة لا يمكن أن يسبق بدايتها.');
        }
        return [
            'project_id' => (int) $project['id'],
            'name' => $this->requiredName('اسم المرحلة'),
            'sort_order' => (int) ($_POST['sort_order'] ?? 0),
            'status' => $status,
            'budget_amount' => round($budget, 2),
            'currency' => $currency,
            'exchange_rate_id' => $conv['exchange_rate_id'],
            'exchange_rate_snapshot' => $conv['snapshot'],
            'converted_budget_amount' => $conv['converted'],
            'progress_percent' => $progress,
            'start_date' => $start,
            'end_date' => $end,
        ];
    }

    private function validStageId(int $projectId): ?int
    {
        $stageId = (int) ($_POST['stage_id'] ?? 0) ?: null;
        if ($stageId !== null && $this->finance->stageProjectId($stageId) !== $projectId) {
            throw new InvalidArgumentException('المرحلة المختارة لا تخص هذا المشروع.');
        }
        return $stageId;
    }

    private function positiveAmount(mixed $value, string $label): float
    {
        // Accepts thousands separators ("1,200,000" / spaces) via the service.
        $amount = FinanceService::parseAmount($value, $label);
        if ($amount <= 0) {
            throw new InvalidArgumentException($label . ' يجب أن يكون أكبر من صفر.');
        }
        return round($amount, 2);
    }

    private function requiredName(string $label = 'الاسم'): string
    {
        $name = trim((string) ($_POST['name'] ?? $_POST['title'] ?? ''));
        if (mb_strlen($name) < 1) {
            throw new InvalidArgumentException($label . ' مطلوب.');
        }
        return $name;
    }

    private function owned(int $id, ?int $ownerProjectId, int $projectId, array $user): int
    {
        if ($id <= 0 || $ownerProjectId !== $projectId) {
            $this->forbidden($user);
        }
        return $id;
    }

    /** @return array<string,mixed> */
    private function accessibleProject(array $user, int $id): array
    {
        $project = $id > 0 ? $this->projects->find($id) : null;
        if ($project === null) {
            $this->notFound($user);
        }
        if (!Project::canAccess($user, $project)) {
            $this->forbidden($user);
        }
        return $project;
    }
}
