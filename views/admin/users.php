<?php
/** @var string $basePath @var array<string,mixed> $user @var array<int,array<string,mixed>> $users @var array<int,array<string,mixed>> $roles @var string $search @var string $csrfToken @var ?string $success @var ?string $error */
$canManage = in_array('users.manage', $user['permissions'] ?? [], true);
$canReset = in_array('users.reset_password', $user['permissions'] ?? [], true);
?>
<section class="welcome">
  <div>
    <h2>إدارة المستخدمين</h2>
    <p>الأدوار والحالة وإعادة تعيين كلمات المرور محلياً دون بريد خارجي. كل عملية مهمة تُسجل في سجل النشاط.</p>
  </div>
  <span class="stage-pill"><i class="bi bi-people" aria-hidden="true"></i> <span class="num"><?= e(count($users)) ?></span> مستخدم</span>
</section>

<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>

<section class="panel" aria-labelledby="users-title">
  <div class="panel-head">
    <div>
      <h3 id="users-title">المستخدمون</h3>
      <p class="panel-sub mb-0">ابحث بالاسم أو البريد، ثم عدّل الدور أو الحالة من نفس الصف.</p>
    </div>
    <form class="search-form" method="get" action="<?= e($basePath) ?>/admin/users" role="search">
      <label class="visually-hidden" for="q">بحث المستخدمين</label>
      <input class="form-control" id="q" name="q" type="search" autocomplete="off" value="<?= e($search) ?>" placeholder="بحث بالاسم أو البريد">
      <button class="btn btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">بحث</span></button>
      <?php if ($search !== ''): ?><a class="btn btn-outline-secondary" href="<?= e($basePath) ?>/admin/users">مسح</a><?php endif; ?>
    </form>
  </div>

  <?php if ($users === []): ?>
    <div class="empty-state">
      <span class="empty-icon"><i class="bi bi-person-search" aria-hidden="true"></i></span>
      <h3>لا توجد نتائج</h3>
      <p>لا يوجد مستخدم يطابق «<?= e($search) ?>». جرّب اسماً أو بريداً آخر.</p>
      <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/admin/users">عرض كل المستخدمين</a>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle bunyan-table">
        <thead>
          <tr>
            <th scope="col">المستخدم</th>
            <th scope="col">الدور</th>
            <th scope="col">الحالة</th>
            <th scope="col">آخر دخول</th>
            <th scope="col" class="text-start">إجراءات</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $row): ?>
          <?php $isSelf = (int) $row['id'] === (int) $user['id']; $active = (int) $row['is_active'] === 1; ?>
          <tr>
            <td>
              <div class="user-cell">
                <span class="avatar avatar-sm" aria-hidden="true"><?= e(mb_substr((string) $row['name'], 0, 1)) ?></span>
                <span>
                  <strong class="d-block"><?= e($row['name']) ?><?php if ($isSelf): ?> <span class="badge text-bg-light border">أنت</span><?php endif; ?></strong>
                  <small class="text-muted" dir="ltr"><?= e($row['email']) ?></small>
                </span>
              </div>
            </td>
            <td>
              <?php if ($canManage): ?>
                <form class="role-form" method="post" action="<?= e($basePath) ?>/admin/users/role">
                  <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                  <input type="hidden" name="user_id" value="<?= e($row['id']) ?>">
                  <label class="visually-hidden" for="role-<?= e($row['id']) ?>">دور <?= e($row['name']) ?></label>
                  <select class="form-select form-select-sm" id="role-<?= e($row['id']) ?>" name="role">
                    <?php foreach ($roles as $role): ?>
                      <option value="<?= e($role['slug']) ?>" <?= ($row['role_slug'] ?? '') === $role['slug'] ? 'selected' : '' ?>><?= e($role['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-sm btn-outline-primary" type="submit">حفظ</button>
                </form>
              <?php else: ?>
                <span class="role-badge"><?= e($row['role_name'] ?? $row['role']) ?></span>
              <?php endif; ?>
            </td>
            <td>
              <span class="status-badge <?= $active ? 'is-active' : 'is-disabled' ?>">
                <i class="bi <?= $active ? 'bi-check-circle-fill' : 'bi-pause-circle-fill' ?>" aria-hidden="true"></i>
                <?= $active ? 'نشط' : 'معطّل' ?>
              </span>
            </td>
            <td class="num text-muted"><?= e($row['last_login_at'] ?? 'لم يدخل بعد') ?></td>
            <td>
              <div class="table-actions">
                <?php if ($canReset): ?>
                  <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#resetModal-<?= e($row['id']) ?>">
                    <i class="bi bi-key ms-1" aria-hidden="true"></i> كلمة المرور
                  </button>
                <?php endif; ?>
                <?php if ($canManage): ?>
                  <button class="btn btn-sm <?= $active ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="button" data-bs-toggle="modal" data-bs-target="#toggleModal-<?= e($row['id']) ?>" <?= $isSelf && $active ? 'disabled title="لا يمكنك تعطيل حسابك الحالي"' : '' ?>>
                    <i class="bi <?= $active ? 'bi-person-dash' : 'bi-person-check' ?> ms-1" aria-hidden="true"></i><?= $active ? 'تعطيل' : 'تفعيل' ?>
                  </button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php foreach ($users as $row): ?>
  <?php $active = (int) $row['is_active'] === 1; ?>
  <?php if ($canReset): ?>
  <div class="modal fade" id="resetModal-<?= e($row['id']) ?>" tabindex="-1" aria-labelledby="resetTitle-<?= e($row['id']) ?>" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content bunyan-modal">
        <form method="post" action="<?= e($basePath) ?>/admin/users/reset-password" novalidate>
          <div class="modal-header">
            <h3 class="modal-title fs-5" id="resetTitle-<?= e($row['id']) ?>">إعادة تعيين كلمة المرور</h3>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
          </div>
          <div class="modal-body">
            <p class="text-muted" style="line-height:1.8">للمستخدم <strong><?= e($row['name']) ?></strong> (<span dir="ltr"><?= e($row['email']) ?></span>). سلّم كلمة المرور الجديدة له شخصياً؛ سيُطلب منه تغييرها عند أول دخول وستُلغى جلساته الحالية.</p>
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="user_id" value="<?= e($row['id']) ?>">
            <div class="mb-3">
              <label class="form-label" for="reset-password-<?= e($row['id']) ?>">كلمة المرور الجديدة</label>
              <input class="form-control" id="reset-password-<?= e($row['id']) ?>" name="new_password" type="password" autocomplete="new-password" required minlength="10" placeholder="10 أحرف على الأقل">
            </div>
            <div class="mb-3">
              <label class="form-label" for="reset-admin-current-<?= e($row['id']) ?>">كلمة مرورك الحالية كمدير (للتأكيد)</label>
              <input class="form-control" id="reset-admin-current-<?= e($row['id']) ?>" name="admin_current_password" type="password" autocomplete="current-password" required>
            </div>
            <div>
              <label class="form-label" for="reset-confirm-<?= e($row['id']) ?>">تأكيد كلمة المرور</label>
              <input class="form-control" id="reset-confirm-<?= e($row['id']) ?>" name="new_password_confirmation" type="password" autocomplete="new-password" required minlength="10">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
            <button type="submit" class="btn btn-primary">إعادة التعيين</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($canManage): ?>
  <div class="modal fade" id="toggleModal-<?= e($row['id']) ?>" tabindex="-1" aria-labelledby="toggleTitle-<?= e($row['id']) ?>" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content bunyan-modal">
        <form method="post" action="<?= e($basePath) ?>/admin/users/toggle-active">
          <div class="modal-header">
            <h3 class="modal-title fs-5" id="toggleTitle-<?= e($row['id']) ?>"><?= $active ? 'تعطيل المستخدم' : 'تفعيل المستخدم' ?></h3>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
          </div>
          <div class="modal-body">
            <p class="mb-0" style="line-height:1.85">
              <?php if ($active): ?>
                سيُمنع <strong><?= e($row['name']) ?></strong> من تسجيل الدخول حتى تعيد تفعيله. لن تُحذف بياناته.
              <?php else: ?>
                سيستطيع <strong><?= e($row['name']) ?></strong> تسجيل الدخول من جديد بنفس كلمة مروره.
              <?php endif; ?>
            </p>
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="user_id" value="<?= e($row['id']) ?>">
            <input type="hidden" name="active" value="<?= $active ? '0' : '1' ?>">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
            <button type="submit" class="btn <?= $active ? 'btn-danger' : 'btn-primary' ?>"><?= $active ? 'تعطيل الحساب' : 'تفعيل الحساب' ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>
<?php endforeach; ?>
