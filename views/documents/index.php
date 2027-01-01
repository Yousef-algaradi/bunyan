<?php /** @var string $basePath @var array $accessibleProjects @var ?array $project @var array $documents @var string $category @var array $categories @var bool $canManage @var int $maxMb @var string $csrfToken @var ?string $success @var ?string $error */
use App\Services\DocumentService;
$pid = $project !== null ? (int) $project['id'] : 0; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div><h2>مستندات المشروع</h2><p>صور ومخططات وفواتير ومستندات وملفات Excel مرتبطة بالمشروع. تُفحص الأنواع والمحتوى والحجم، وتُحفظ بأسماء عشوائية خارج مجلد الويب، والتنزيل بصلاحية الوصول للمشروع فقط.</p></div>
  <form class="toolbar" method="get" action="<?= e($basePath) ?>/documents">
    <div><label class="form-label" for="doc-project">المشروع</label>
      <select class="form-select" id="doc-project" name="project_id" onchange="this.form.submit()">
        <?php if ($accessibleProjects === []): ?><option value="">لا مشاريع</option><?php endif; ?>
        <?php foreach ($accessibleProjects as $candidate): ?>
          <option value="<?= e($candidate['id']) ?>" <?= $pid === (int) $candidate['id'] ? 'selected' : '' ?>><?= e($candidate['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div><label class="form-label" for="doc-category">التصنيف</label>
      <select class="form-select" id="doc-category" name="category" onchange="this.form.submit()">
        <option value="">كل التصنيفات</option>
        <?php foreach ($categories as $slug => $label): ?>
          <option value="<?= e($slug) ?>" <?= $category === $slug ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline-primary py-2 px-3" type="submit">عرض</button>
  </form>
</section>

<?php if ($project === null): ?>
  <section class="panel"><div class="empty-state"><span class="empty-icon"><i class="bi bi-folder2-open" aria-hidden="true"></i></span>
    <h3>لا مشروع لعرض مستنداته</h3><p>أنشئ مشروعاً أولاً، ثم ارفع صوره ومخططاته وفواتيره هنا.</p>
    <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a></div></section>
<?php else: ?>

<?php if ($canManage): ?>
<section class="panel">
  <h3>رفع مستند جديد</h3>
  <p class="panel-sub">الأنواع المقبولة: JPG وPNG وGIF وWebP وPDF وExcel وWord وTXT وDWG — بحد أقصى <?= e($maxMb) ?> ميغابايت. يُرفض أي ملف لا يطابق محتواه امتداده، ولا تُقبل الملفات التنفيذية أبداً.</p>
  <form method="post" action="<?= e($basePath) ?>/documents/store" enctype="multipart/form-data" class="form-grid align-items-end">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="project_id" value="<?= e($pid) ?>">
    <div><label class="form-label" for="doc-file">الملف</label>
      <input class="form-control" id="doc-file" type="file" name="document" required accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.xlsx,.xls,.csv,.docx,.doc,.txt,.dwg"></div>
    <div><label class="form-label" for="doc-title">العنوان</label>
      <input class="form-control" id="doc-title" type="text" name="title" maxlength="190" placeholder="مثال: فاتورة حديد التسليح"></div>
    <div><label class="form-label" for="doc-cat">التصنيف</label>
      <select class="form-select" id="doc-cat" name="category">
        <?php foreach ($categories as $slug => $label): ?><option value="<?= e($slug) ?>"><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label" for="doc-notes">ملاحظات</label>
      <input class="form-control" id="doc-notes" type="text" name="notes" maxlength="500"></div>
    <button class="btn btn-primary py-2 px-4" type="submit"><i class="bi bi-upload ms-1" aria-hidden="true"></i> رفع المستند</button>
  </form>
</section>
<?php endif; ?>

<section class="panel section-gap">
  <h3>مستندات <?= e($project['name']) ?> (<?= e(count($documents)) ?>)</h3>
  <?php if ($documents === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-file-earmark" aria-hidden="true"></i></span>
      <h3>لا مستندات بعد</h3><p>ارفع أول صورة أو مخطط أو فاتورة لهذا المشروع من النموذج أعلاه.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="bunyan-table"><thead><tr>
    <th scope="col">العنوان</th><th scope="col">التصنيف</th><th scope="col">الملف</th><th scope="col">الحجم</th><th scope="col">رفعه</th><th scope="col">التاريخ</th><th scope="col">إجراءات</th>
  </tr></thead><tbody>
    <?php foreach ($documents as $doc): ?>
      <tr>
        <td><strong><?= e($doc['title']) ?></strong><?php if (!empty($doc['notes'])): ?><div class="doc-meta"><?= e($doc['notes']) ?></div><?php endif; ?></td>
        <td><?= e($categories[(string) $doc['category']] ?? $doc['category']) ?></td>
        <td><span dir="ltr"><?= e($doc['original_name']) ?></span><div class="doc-meta"><?= e(strtoupper((string) $doc['extension'])) ?></div></td>
        <td><?= e(DocumentService::humanSize((int) $doc['size_bytes'])) ?></td>
        <td><?= e($doc['uploader_name'] ?? '—') ?></td>
        <td class="num"><?= e(substr((string) $doc['created_at'], 0, 10)) ?></td>
        <td><div class="table-actions">
          <a class="btn btn-outline-primary btn-sm px-3" href="<?= e($basePath) ?>/documents/download?id=<?= e($doc['id']) ?>"><i class="bi bi-download ms-1" aria-hidden="true"></i> تنزيل</a>
          <?php if ($canManage): ?>
          <button class="btn btn-outline-danger btn-sm px-3" type="button" data-bs-toggle="modal" data-bs-target="#delete-doc-<?= e($doc['id']) ?>">حذف</button>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php if ($canManage): foreach ($documents as $doc): ?>
  <div class="modal fade" id="delete-doc-<?= e($doc['id']) ?>" tabindex="-1" aria-labelledby="delete-doc-title-<?= e($doc['id']) ?>" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content bunyan-modal">
      <div class="modal-header"><h2 class="modal-title fs-5" id="delete-doc-title-<?= e($doc['id']) ?>">حذف مستند</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button></div>
      <div class="modal-body">سيُحذف «<?= e($doc['title']) ?>» وملفه نهائياً من المشروع. هل أنت متأكد؟</div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-primary px-3" data-bs-dismiss="modal">إلغاء</button>
        <form method="post" action="<?= e($basePath) ?>/documents/delete">
          <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" name="id" value="<?= e($doc['id']) ?>">
          <button type="submit" class="btn btn-danger px-3">حذف نهائي</button>
        </form>
      </div>
    </div></div>
  </div>
  <?php endforeach; endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
