<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivityLog;

final class ActivityController extends Controller
{
    public function index(): void
    {
        $user = $this->user('activity.view');
        $filter = (string) ($_GET['action'] ?? '');
        $allowedPrefixes = ['', 'auth.', 'project.', 'material', 'expense.', 'purchase.', 'budget.', 'plan.', 'boq.', 'calculation.', 'report.', 'document.', 'admin.'];
        if (!in_array($filter, $allowedPrefixes, true) && !isset(ActivityLog::LABELS[$filter])) {
            $filter = '';
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 50;
        $result = $this->activity->listPaged($perPage, ($page - 1) * $perPage, $filter);
        $this->render('activity/index', 'سجل العمليات | بُنيان', '/activity', $user, [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'perPage' => $perPage,
            'filter' => $filter,
        ]);
    }
}
