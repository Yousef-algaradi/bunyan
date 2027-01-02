<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Journey;
use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * The 8-stage home-building journey. Stage completion is always derived
 * from real project data (needs, floor_plans, design_customizations,
 * calculation_runs/boq_items, budgets, project_stages, expenses) — never
 * from a manually toggled flag. syncProgress() persists that derived state
 * into journey_progress for display/history.
 */
final class JourneyService
{
    /** @var array<string,array{title:string,description:string}> */
    public const STAGES = [
        'project_data' => [
            'title' => 'بيانات المشروع والاحتياجات',
            'description' => 'بيانات الأرض والمشروع وعدد الغرف والمجالس والحمامات التي تحتاجها.',
        ],
        'plan_suggestions' => [
            'title' => 'اقتراحات المخطط',
            'description' => 'اختر مخططاً من الاقتراحات المولدة حسب احتياجاتك أو ارسم مخططك في المحرر.',
        ],
        'customize' => [
            'title' => 'تخصيص التصميم',
            'description' => 'لوحة الألوان وخامات الأرضية والأبواب والنوافذ وأسلوب الأثاث.',
        ],
        'view_3d' => [
            'title' => 'العرض ثلاثي الأبعاد',
            'description' => 'شاهد بيتك بجدرانه وغرفه في عرض ثلاثي الأبعاد قبل التنفيذ.',
        ],
        'quantities' => [
            'title' => 'حساب الكميات',
            'description' => 'حساب كميات المواد وجدول الكميات BOQ من المخطط المحفوظ.',
        ],
        'budget' => [
            'title' => 'الميزانية',
            'description' => 'حدّد ميزانية المشروع وتابع المصروفات مقابلها.',
        ],
        'construction' => [
            'title' => 'مراحل البناء',
            'description' => 'تابع تقدم مراحل التنفيذ والمصروفات أولاً بأول.',
        ],
        'report_tour' => [
            'title' => 'التقرير والجولة النهائية',
            'description' => 'تقرير شامل بالمخطط والكميات والميزانية جاهز للطباعة والمشاركة.',
        ],
    ];

    private Journey $journey;

    public function __construct(private PDO $pdo, ?Journey $journey = null)
    {
        $this->journey = $journey ?? new Journey($pdo);
    }

    /** Relative link to the existing page that serves a stage. */
    public static function link(string $stage, int $projectId, ?int $planId = null): string
    {
        return match ($stage) {
            'project_data' => '/projects/show?id=' . $projectId,
            // Builder v3 fix: suggestions/customize have their own journey pages;
            // the old links sent both stages to the plan list / 2D editor instead.
            'plan_suggestions' => '/journey/suggestions?project_id=' . $projectId,
            'customize' => '/journey/customize?project_id=' . $projectId,
            'view_3d' => $planId !== null && $planId > 0
                ? '/plans/3d?id=' . $planId
                : '/plans?project_id=' . $projectId,
            'quantities' => '/calculations?project_id=' . $projectId
                . ($planId !== null && $planId > 0 ? '&plan_id=' . $planId : ''),
            'budget', 'construction' => '/finance?project_id=' . $projectId,
            'report_tour' => '/reports?project_id=' . $projectId,
            default => '/projects/show?id=' . $projectId,
        };
    }

    /**
     * Evaluates every stage from real data.
     *
     * @param array<string,mixed> $project project row (must contain id)
     * @return array{stages:array<int,array{key:string,title:string,description:string,complete:bool,requirements:array<int,array{label:string,done:bool}>,link:string}>,percent:int,current_key:?string,plan_id:?int}
     */
    public function stagesFor(array $project): array
    {
        $projectId = (int) ($project['id'] ?? 0);
        if ($projectId <= 0) {
            throw new InvalidArgumentException('بيانات المشروع لا تحتوي على معرف صالح.');
        }

        $needs = $this->safe(fn (): ?array => $this->journey->needs($projectId));
        $customization = $this->safe(fn (): ?array => $this->journey->customization($projectId));
        $plan = $this->latestPlan($projectId);
        $planId = $plan !== null ? (int) $plan['id'] : null;
        $planHasGeometry = $plan !== null && $this->planHasWallsAndRooms((string) $plan['plan_data']);
        $hasCalculation = $this->countRows('calculation_runs', $projectId) > 0
            || $this->countRows('boq_items', $projectId) > 0;
        $hasBudget = $this->countRows('budgets', $projectId) > 0;
        $constructionStarted = $this->constructionStarted($projectId);
        $hasLand = (float) ($project['land_length'] ?? 0) > 0 && (float) ($project['land_width'] ?? 0) > 0;

        $definitions = [
            'project_data' => [
                ['label' => 'إنشاء المشروع', 'done' => true],
                ['label' => 'تسجيل أبعاد الأرض', 'done' => $hasLand],
                ['label' => 'حفظ احتياجات الغرف والمجالس والحمامات', 'done' => $needs !== null],
            ],
            'plan_suggestions' => [
                ['label' => 'حفظ احتياجات المشروع أولاً', 'done' => $needs !== null],
                ['label' => 'اختيار أو إنشاء مخطط للمشروع', 'done' => $plan !== null],
            ],
            'customize' => [
                ['label' => 'وجود مخطط محفوظ', 'done' => $plan !== null],
                ['label' => 'حفظ تخصيص الألوان والخامات', 'done' => $customization !== null],
            ],
            'view_3d' => [
                ['label' => 'مخطط فيه جدران وغرف', 'done' => $planHasGeometry],
            ],
            'quantities' => [
                ['label' => 'مخطط فيه جدران وغرف', 'done' => $planHasGeometry],
                ['label' => 'تشغيل حساب كميات أو وجود بنود BOQ', 'done' => $hasCalculation],
            ],
            'budget' => [
                ['label' => 'تسجيل ميزانية للمشروع', 'done' => $hasBudget],
            ],
            'construction' => [
                ['label' => 'بدء مرحلة بناء (تقدم أكبر من صفر) أو تسجيل مصروف', 'done' => $constructionStarted],
            ],
            'report_tour' => [
                ['label' => 'مخطط محفوظ', 'done' => $plan !== null],
                ['label' => 'حساب كميات منجز', 'done' => $hasCalculation],
                ['label' => 'ميزانية مسجلة', 'done' => $hasBudget],
            ],
        ];

        // Completion rules per contract (requirements above explain them).
        $complete = [
            'project_data' => $needs !== null,
            'plan_suggestions' => $plan !== null,
            'customize' => $customization !== null,
            'view_3d' => $planHasGeometry,
            'quantities' => $hasCalculation,
            'budget' => $hasBudget,
            'construction' => $constructionStarted,
            'report_tour' => $plan !== null && $hasCalculation && $hasBudget,
        ];

        $stages = [];
        $currentKey = null;
        $completedCount = 0;
        foreach (self::STAGES as $key => $meta) {
            $isComplete = $complete[$key];
            if ($isComplete) {
                $completedCount++;
            } elseif ($currentKey === null) {
                $currentKey = $key;
            }
            $stages[] = [
                'key' => $key,
                'title' => $meta['title'],
                'description' => $meta['description'],
                'complete' => $isComplete,
                'requirements' => $definitions[$key],
                'link' => self::link($key, $projectId, $planId),
            ];
        }

        return [
            'stages' => $stages,
            'percent' => (int) round($completedCount / count(self::STAGES) * 100),
            'current_key' => $currentKey,
            'plan_id' => $planId,
        ];
    }

    /**
     * Persists the derived stage states into journey_progress and returns
     * the same evaluation shape as stagesFor().
     *
     * @return array{stages:array<int,array<string,mixed>>,percent:int,current_key:?string,plan_id:?int}
     */
    public function syncProgress(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM projects WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $projectId]);
        $project = $stmt->fetch();
        if (!is_array($project)) {
            throw new InvalidArgumentException('المشروع غير موجود.');
        }
        $evaluation = $this->stagesFor($project);
        foreach ($evaluation['stages'] as $stage) {
            $status = $stage['complete']
                ? 'completed'
                : ($stage['key'] === $evaluation['current_key'] ? 'in_progress' : 'pending');
            $this->journey->saveProgress($projectId, (string) $stage['key'], $status);
        }
        return $evaluation;
    }

    /** Runs a query that may hit a not-yet-migrated 008 table; treats that as "no data". */
    private function safe(callable $query): mixed
    {
        try {
            return $query();
        } catch (PDOException) {
            return null;
        }
    }

    /** @return array<string,mixed>|null */
    private function latestPlan(int $projectId): ?array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, plan_data FROM floor_plans WHERE project_id = :project_id ORDER BY updated_at DESC, id DESC LIMIT 1'
            );
            $stmt->execute(['project_id' => $projectId]);
            $row = $stmt->fetch();
            return is_array($row) ? $row : null;
        } catch (PDOException) {
            return null;
        }
    }

    private function planHasWallsAndRooms(string $planJson): bool
    {
        $plan = json_decode($planJson, true);
        if (!is_array($plan) || !is_array($plan['floors'] ?? null)) {
            return false;
        }
        foreach ($plan['floors'] as $floor) {
            if (is_array($floor)
                && is_array($floor['walls'] ?? null) && $floor['walls'] !== []
                && is_array($floor['rooms'] ?? null) && $floor['rooms'] !== []) {
                return true;
            }
        }
        return false;
    }

    private function countRows(string $table, int $projectId): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE project_id = :project_id');
            $stmt->execute(['project_id' => $projectId]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException) {
            return 0;
        }
    }

    private function constructionStarted(int $projectId): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM project_stages
                 WHERE project_id = :project_id
                   AND (progress_percent > 0 OR status IN ('in_progress', 'completed'))"
            );
            $stmt->execute(['project_id' => $projectId]);
            if ((int) $stmt->fetchColumn() > 0) {
                return true;
            }
        } catch (PDOException) {
            // fall through to expenses
        }
        return $this->countRows('expenses', $projectId) > 0;
    }
}
