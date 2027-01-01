<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Material;
use App\Services\CurrencyService;
use InvalidArgumentException;

final class MaterialsController extends Controller
{
    private Material $materials;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->materials = new Material($this->pdo);
    }

    public function index(): void
    {
        $user = $this->user('materials.view');
        $search = (string) ($_GET['q'] ?? '');
        $categoryId = (int) ($_GET['category_id'] ?? 0);
        $historyFor = (int) ($_GET['material_id'] ?? 0);
        $this->render('materials/index', 'المواد والموردون | بُنيان', '/materials', $user, [
            'materials' => $this->materials->listMaterials($search, $categoryId ?: null),
            'categories' => $this->materials->categories(),
            'suppliers' => $this->materials->suppliers(),
            'recentPrices' => $this->materials->recentPrices(20),
            'history' => $historyFor > 0 ? $this->materials->priceHistory($historyFor) : [],
            'historyMaterial' => $historyFor > 0 ? $this->materials->findMaterial($historyFor) : null,
            'search' => $search,
            'categoryId' => $categoryId,
            'canManage' => in_array('materials.manage', $user['permissions'] ?? [], true),
        ]);
    }

    public function store(): void
    {
        $user = $this->user('materials.manage');
        $this->guardCsrf('/materials');
        try {
            $action = (string) ($_POST['action'] ?? '');
            $name = trim((string) ($_POST['name'] ?? ''));
            if (!str_contains($action, 'delete') && $action !== 'price_create' && mb_strlen($name) < 1) {
                throw new InvalidArgumentException('الاسم مطلوب.');
            }
            switch ($action) {
                case 'category_create':
                    $id = $this->materials->createCategory($name, (string) ($_POST['description'] ?? ''));
                    $this->activity->record((int) $user['id'], 'material_category.created', 'material_category', $id);
                    break;
                case 'category_update':
                    $id = (int) ($_POST['id'] ?? 0);
                    $this->materials->updateCategory($id, $name, (string) ($_POST['description'] ?? ''));
                    $this->activity->record((int) $user['id'], 'material_category.updated', 'material_category', $id);
                    break;
                case 'category_delete':
                    $id = (int) ($_POST['id'] ?? 0);
                    $this->materials->deleteCategory($id);
                    $this->activity->record((int) $user['id'], 'material_category.deleted', 'material_category', $id);
                    break;
                case 'supplier_create':
                case 'supplier_update':
                    $data = [
                        'name' => $name,
                        'phone' => trim((string) ($_POST['phone'] ?? '')) ?: null,
                        'email' => trim((string) ($_POST['email'] ?? '')) ?: null,
                        'address' => trim((string) ($_POST['address'] ?? '')) ?: null,
                        'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
                    ];
                    if ($data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException('بريد المورد غير صالح.');
                    }
                    if ($action === 'supplier_create') {
                        $id = $this->materials->createSupplier($data);
                        $this->activity->record((int) $user['id'], 'supplier.created', 'supplier', $id);
                    } else {
                        $id = (int) ($_POST['id'] ?? 0);
                        $this->materials->updateSupplier($id, $data);
                        $this->activity->record((int) $user['id'], 'supplier.updated', 'supplier', $id);
                    }
                    break;
                case 'supplier_delete':
                    $id = (int) ($_POST['id'] ?? 0);
                    if ($this->materials->supplierUsage($id) > 0) {
                        throw new InvalidArgumentException('لا يمكن حذف مورد مرتبط بأسعار أو مشتريات سابقة حتى لا يضيع السجل التاريخي.');
                    }
                    $this->materials->deleteSupplier($id);
                    $this->activity->record((int) $user['id'], 'supplier.deleted', 'supplier', $id);
                    break;
                case 'material_create':
                case 'material_update':
                    $unit = trim((string) ($_POST['unit'] ?? ''));
                    if (mb_strlen($unit) < 1) {
                        throw new InvalidArgumentException('وحدة القياس مطلوبة مثل كيس أو متر مكعب أو طن.');
                    }
                    $categoryId = (int) ($_POST['category_id'] ?? 0) ?: null;
                    if ($action === 'material_create') {
                        $id = $this->materials->createMaterial($categoryId, $name, $unit, (string) ($_POST['description'] ?? ''));
                        $this->activity->record((int) $user['id'], 'material.created', 'material', $id);
                    } else {
                        $id = (int) ($_POST['id'] ?? 0);
                        $this->materials->updateMaterial($id, $categoryId, $name, $unit, (string) ($_POST['description'] ?? ''), ($_POST['is_active'] ?? '1') === '1');
                        $this->activity->record((int) $user['id'], 'material.updated', 'material', $id);
                    }
                    break;
                case 'material_delete':
                    $id = (int) ($_POST['id'] ?? 0);
                    if ($this->materials->materialUsage($id) > 0) {
                        throw new InvalidArgumentException('لا يمكن حذف مادة مرتبطة بمشتريات سابقة. عطّلها بدلاً من حذفها.');
                    }
                    $this->materials->deleteMaterial($id);
                    $this->activity->record((int) $user['id'], 'material.deleted', 'material', $id);
                    break;
                case 'price_create':
                    $materialId = (int) ($_POST['material_id'] ?? 0);
                    if ($this->materials->findMaterial($materialId) === null) {
                        throw new InvalidArgumentException('المادة غير موجودة.');
                    }
                    $price = (float) ($_POST['price'] ?? 0);
                    if ($price <= 0) {
                        throw new InvalidArgumentException('السعر يجب أن يكون أكبر من صفر.');
                    }
                    $currency = CurrencyService::assertCurrency((string) ($_POST['currency'] ?? 'YER'));
                    $date = CurrencyService::assertDate((string) ($_POST['price_date'] ?? date('Y-m-d')), 'تاريخ تحديث السعر');
                    $id = $this->materials->addPrice($materialId, (int) ($_POST['supplier_id'] ?? 0) ?: null, $price, $currency, $date, (string) ($_POST['notes'] ?? ''), (int) $user['id']);
                    $this->activity->record((int) $user['id'], 'material_price.created', 'material_price', $id, ['material_id' => $materialId, 'price' => $price, 'currency' => $currency, 'price_date' => $date]);
                    $this->ok('/materials?material_id=' . $materialId, 'تم تسجيل السعر الجديد مع الاحتفاظ بالأسعار السابقة في السجل.');
                default:
                    throw new InvalidArgumentException('عملية غير معروفة.');
            }
            $this->ok('/materials', 'تم الحفظ بنجاح.');
        } catch (\Throwable $e) {
            $this->fail('/materials', $e, 'تعذر الحفظ. تحقق من عدم تكرار الاسم أو المادة مع نفس الوحدة.');
        }
    }
}
