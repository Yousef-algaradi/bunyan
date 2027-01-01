<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Contextual assistant suggestions from local rules only (offline).
 * It never invents prices: material suggestions use only prices passed in
 * $context['materials'] (name/price/currency rows recorded in the system).
 */
final class AssistantService
{
    /**
     * @param array<string,mixed> $project project row
     * @param array<string,mixed>|null $needs project_needs row or null
     * @param array<int,array<string,mixed>> $journeyStages stages from JourneyService::stagesFor()['stages']
     * @param array<string,mixed> $context optional: rooms[], materials[], budget_remaining,
     *        budget_total, expenses_total, delayed_stages[], stage_delay_days,
     *        customization, plan_options[] (title/total_area), has_plan
     * @return array<int,array{key:string,stage:string,title:string,body:string,action_label:string,action_link:string}>
     */
    public function suggestions(array $project, ?array $needs, array $journeyStages, array $context = []): array
    {
        $projectId = (int) ($project['id'] ?? 0);
        $planId = isset($context['plan_id']) ? (int) $context['plan_id'] : null;
        $stageComplete = [];
        $currentKey = null;
        foreach ($journeyStages as $stage) {
            if (!is_array($stage) || !isset($stage['key'])) {
                continue;
            }
            $stageComplete[(string) $stage['key']] = !empty($stage['complete']);
            if ($currentKey === null && empty($stage['complete'])) {
                $currentKey = (string) $stage['key'];
            }
        }
        $link = static fn (string $stage): string => JourneyService::link($stage, $projectId, $planId);

        $out = [];
        $add = static function (string $key, string $stage, string $title, string $body, string $actionLabel, string $actionLink) use (&$out): void {
            foreach ($out as $existing) {
                if ($existing['key'] === $key) {
                    return;
                }
            }
            $out[] = [
                'key' => $key, 'stage' => $stage, 'title' => $title, 'body' => $body,
                'action_label' => $actionLabel, 'action_link' => $actionLink,
            ];
        };

        // --- Missing base data -------------------------------------------------
        if ($needs === null) {
            $add('missing_needs', 'project_data', 'حدّد احتياجات بيتك أولاً',
                'لم تُحفظ احتياجات المشروع بعد. حدّد عدد غرف النوم والمجالس والصالات والمطابخ والحمامات، وسيولّد بُنيان اقتراحات مخطط تناسبها.',
                'تسجيل الاحتياجات', $link('project_data'));
        }
        $hasLand = (float) ($project['land_length'] ?? 0) > 0 && (float) ($project['land_width'] ?? 0) > 0;
        if (!$hasLand) {
            $add('missing_land', 'project_data', 'أبعاد الأرض غير مسجلة',
                'بدون طول الأرض وعرضها تُبنى اقتراحات المخطط على افتراض مؤقت. سجّل الأبعاد الحقيقية لتحصل على توزيع يناسب أرضك بعد الارتداد.',
                'تعديل بيانات المشروع', '/projects/edit?id=' . $projectId);
        }
        if ((float) ($project['budget_amount'] ?? 0) <= 0 && empty($stageComplete['budget'])) {
            $add('missing_budget', 'budget', 'لم تُحدد ميزانية للمشروع',
                'تسجيل ميزانية تقريبية يساعدك على مقارنة كلفة الكميات والمصروفات أولاً بأول وتنبيهك قبل أي تجاوز.',
                'تسجيل الميزانية', $link('budget'));
        }

        // --- Plan choice --------------------------------------------------------
        $hasPlan = array_key_exists('has_plan', $context)
            ? (bool) $context['has_plan']
            : !empty($stageComplete['plan_suggestions']);
        if ($needs !== null && !$hasPlan) {
            $options = is_array($context['plan_options'] ?? null) ? $context['plan_options'] : [];
            if (count($options) > 1) {
                $areas = [];
                foreach ($options as $option) {
                    if (is_array($option) && isset($option['title'], $option['total_area'])) {
                        $areas[] = (string) $option['title'] . ' (' . $this->fmt((float) $option['total_area']) . ' م²)';
                    }
                }
                $body = 'قارن بين الاقتراحات المولدة حسب احتياجاتك' . ($areas !== [] ? ': ' . implode('، ', $areas) : '')
                    . '. راجع مساحة كل غرفة وموقع المجلس وغرف النوم قبل الاعتماد، ويمكنك تعديل المخطط المختار في المحرر.';
            } else {
                $body = 'احتياجاتك محفوظة، والخطوة التالية اختيار مخطط من الاقتراحات المولدة أو رسم مخططك في المحرر ثنائي الأبعاد.';
            }
            $add('choose_plan', 'plan_suggestions', 'اختر مخطط بيتك', $body, 'عرض اقتراحات المخطط', $link('plan_suggestions'));
        }

        // --- Small rooms (only from rooms actually passed in) -------------------
        $rooms = is_array($context['rooms'] ?? null) ? $context['rooms'] : [];
        $small = [];
        foreach ($rooms as $room) {
            if (!is_array($room) || !isset($room['name'])) {
                continue;
            }
            $width = (float) ($room['width'] ?? 0);
            $depth = (float) ($room['depth'] ?? 0);
            $area = isset($room['area']) ? (float) $room['area'] : $width * $depth;
            if ($area > 0 && ($area < 6.0 || ($width > 0 && $width < 2.2) || ($depth > 0 && $depth < 2.2))) {
                $small[] = ['name' => (string) $room['name'], 'width' => $width, 'depth' => $depth, 'area' => $area];
            }
        }
        usort($small, static fn (array $a, array $b): float => $a['area'] <=> $b['area']);
        foreach (array_slice($small, 0, 2) as $i => $room) {
            $dims = $room['width'] > 0 && $room['depth'] > 0
                ? ' (' . $this->fmt($room['width']) . ' × ' . $this->fmt($room['depth']) . ' م، ' . $this->fmt($room['area']) . ' م²)'
                : ' (' . $this->fmt($room['area']) . ' م²)';
            $add('small_room_' . ($i + 1), 'plan_suggestions', 'غرفة ضيقة: ' . $room['name'],
                'مساحة «' . $room['name'] . '»' . $dims . ' صغيرة نسبياً وقد تضيق بالأثاث. جرّب اقتراحاً آخر، أو قلّص عدد الغرف، أو وسّعها على حساب صالة أو مجلس أكبر من حاجتك في المحرر.',
                'مراجعة المخطط', $link('plan_suggestions'));
        }

        // --- Design / colors -----------------------------------------------------
        $hasCustomization = array_key_exists('customization', $context)
            ? !empty($context['customization'])
            : !empty($stageComplete['customize']);
        if ($hasPlan && !$hasCustomization) {
            $paletteTitles = array_map(static fn (array $p): string => $p['title'], DesignCatalog::palettes());
            $add('palette_suggestion', 'customize', 'خصّص ألوان وخامات بيتك',
                'جرّب لوحات متناسقة جاهزة: ' . implode('، ', $paletteTitles)
                . '. اللوحات الفاتحة توسّع الغرف الصغيرة بصرياً، ويمكنك تعديل كل لون وخامة بعد اختيار اللوحة.',
                'تخصيص التصميم', $link('customize'));
        }

        // --- Quantities explanation ---------------------------------------------
        if (!empty($stageComplete['view_3d']) && empty($stageComplete['quantities'])) {
            $add('explain_quantities', 'quantities', 'كيف تُحسب الكميات؟',
                'من المخطط المحفوظ تُحسب أطوال الجدران ومساحات الغرف والفتحات، ثم تُشتق كميات البلوك والخرسانة والدهان وغيرها بافتراضات معلنة يمكنك مراجعتها، وتُجمع في جدول كميات BOQ قابل للتعديل والتصدير.',
                'تشغيل حساب الكميات', $link('quantities'));
        }

        // --- Materials: only real recorded prices --------------------------------
        $materials = [];
        foreach (is_array($context['materials'] ?? null) ? $context['materials'] : [] as $material) {
            if (is_array($material) && isset($material['name'], $material['price']) && (float) $material['price'] > 0) {
                $materials[] = [
                    'name' => (string) $material['name'],
                    'price' => (float) $material['price'],
                    'currency' => (string) ($material['currency'] ?? ($project['base_currency'] ?? '')),
                ];
            }
        }
        if ($materials !== []) {
            usort($materials, static fn (array $a, array $b): float => $a['price'] <=> $b['price']);
            $cheapest = $materials[0];
            $priceText = $this->fmt($cheapest['price']) . ($cheapest['currency'] !== '' ? ' ' . $cheapest['currency'] : '');
            $remaining = isset($context['budget_remaining']) ? (float) $context['budget_remaining'] : null;
            if ($remaining !== null && $cheapest['price'] > $remaining) {
                $add('material_over_budget', 'budget', 'أرخص بديل مسجل يتجاوز المتبقي',
                    'أرخص سعر مسجل لديك هو «' . $cheapest['name'] . '» بسعر ' . $priceText
                    . '، وهو أعلى من المتبقي من الميزانية (' . $this->fmt($remaining) . '). راجع الكميات أو سجّل أسعار موردين آخرين قبل الشراء.',
                    'مراجعة الميزانية', $link('budget'));
            } else {
                $body = 'من الأسعار المسجلة فعلياً في النظام، الأرخص هو «' . $cheapest['name'] . '» بسعر ' . $priceText . '.';
                if ($remaining !== null) {
                    $body .= ' المتبقي من ميزانيتك ' . $this->fmt($remaining) . '، فيقع هذا السعر ضمنه.';
                }
                $body .= ' قارن الجودة والوحدة قبل الاعتماد، فالأرخص ليس دائماً الأنسب.';
                $add('cheapest_material', 'quantities', 'بديل مادة بسعر مسجل', $body, 'عرض الكميات والأسعار', $link('quantities'));
            }
        }

        // --- Budget overrun -------------------------------------------------------
        $remaining = isset($context['budget_remaining']) ? (float) $context['budget_remaining'] : null;
        $budgetTotal = isset($context['budget_total']) ? (float) $context['budget_total'] : null;
        $expensesTotal = isset($context['expenses_total']) ? (float) $context['expenses_total'] : null;
        if (($remaining !== null && $remaining < 0)
            || ($budgetTotal !== null && $expensesTotal !== null && $budgetTotal > 0 && $expensesTotal > $budgetTotal)) {
            $detail = $budgetTotal !== null && $expensesTotal !== null
                ? 'المصروفات المسجلة ' . $this->fmt($expensesTotal) . ' مقابل ميزانية ' . $this->fmt($budgetTotal) . '.'
                : 'المتبقي من الميزانية أصبح سالباً (' . $this->fmt((float) $remaining) . ').';
            $add('budget_overrun', 'budget', 'تنبيه: تجاوز الميزانية',
                $detail . ' راجع بنود المصروفات وجدول الكميات، وقلّص بنوداً أو أجّلها قبل متابعة الصرف.',
                'مراجعة المصروفات', $link('budget'));
        }

        // --- Delayed construction stage ------------------------------------------
        $delayed = is_array($context['delayed_stages'] ?? null)
            ? array_values(array_filter(array_map(static fn ($s): string => is_string($s) ? trim($s) : '', $context['delayed_stages'])))
            : [];
        $delayDays = (int) ($context['stage_delay_days'] ?? 0);
        if ($delayed !== [] || $delayDays > 0) {
            $body = $delayed !== []
                ? 'مراحل متأخرة عن موعدها: ' . implode('، ', $delayed) . '.'
                : 'توجد مرحلة بناء متأخرة بمقدار ' . $delayDays . ' يوماً عن موعدها المخطط.';
            $body .= ' حدّث نسبة التقدم والمواعيد، وراجع أثر التأخير على المراحل التالية والميزانية.';
            $add('stage_delay', 'construction', 'تنبيه: تأخر مرحلة بناء', $body, 'متابعة مراحل البناء', $link('construction'));
        }

        // --- Next journey step fallback -------------------------------------------
        if ($currentKey !== null && isset(JourneyService::STAGES[$currentKey])) {
            $covered = false;
            foreach ($out as $suggestion) {
                if ($suggestion['stage'] === $currentKey) {
                    $covered = true;
                    break;
                }
            }
            if (!$covered) {
                $meta = JourneyService::STAGES[$currentKey];
                $add('next_step_' . $currentKey, $currentKey, 'خطوتك التالية: ' . $meta['title'],
                    $meta['description'], 'المتابعة', $link($currentKey));
            }
        }

        return array_slice($out, 0, 8);
    }

    private function fmt(float $value): string
    {
        $formatted = number_format($value, 2, '.', ',');
        return rtrim(rtrim($formatted, '0'), '.');
    }
}
