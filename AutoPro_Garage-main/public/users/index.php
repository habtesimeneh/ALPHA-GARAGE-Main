<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
require_once APP_ROOT . '/app/views/layout.php';
$me = require_login();
require_permission('users.manage');

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $targetId = post_int('user_id');
    if ($action === 'delete' && $targetId > 0) {
        $target = Database::one(
            'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$targetId]
        );
        if (!$target) {
            flash('danger', t('User not found.', 'User not found.'));
        } elseif ((int) $target['id'] === (int) $me['id']) {
            flash('danger', t('You cannot remove your own account.', 'You cannot remove your own account.'));
        } elseif ($target['role_name'] === 'administrator' && !empty($target['is_active'])
            && (int) Database::value('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = "administrator" AND u.is_active = 1') <= 1) {
            flash('danger', t('At least one active administrator is required.', 'At least one active administrator is required.'));
        } else {
            try {
                Database::transaction(function () use ($targetId, $target) {
                    Database::run('UPDATE mechanics SET is_active = 0, user_id = NULL WHERE user_id = ?', [$targetId]);
                    Database::run('DELETE FROM users WHERE id = ?', [$targetId]);
                    AuditLogger::log(
                        'user_deleted',
                        'users',
                        $targetId,
                        ['username' => $target['username'], 'email' => $target['email'], 'role' => $target['role_name']],
                        null
                    );
                });
                flash('success', t('User removed.', 'User removed.'));
            } catch (PDOException $e) {
                // If historical records reference this user, deactivate & revoke access safely
                Database::transaction(function () use ($targetId, $target) {
                    Database::run(
                        'UPDATE users SET is_active = 0, remember_token = NULL, remember_expires_at = NULL WHERE id = ?',
                        [$targetId]
                    );
                    AuthService::bumpSessionVersion($targetId);
                    Database::run('UPDATE mechanics SET is_active = 0 WHERE user_id = ?', [$targetId]);
                    AuditLogger::log(
                        'user_deactivated',
                        'users',
                        $targetId,
                        ['username' => $target['username'], 'is_active' => $target['is_active']],
                        ['is_active' => 0, 'reason' => 'archived_due_to_history']
                    );
                });
                flash('success', t('User has historical records and was deactivated safely.', 'User has historical records and was deactivated safely.'));
            }
        }
        redirect('users/');
    }
}

$rows = Database::all('SELECT u.*, r.label AS role_label FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.is_active DESC, u.full_name');
ui_header('Users', 'users');
page_header('Users', 'Create accounts, assign roles, deactivate leavers', '<a class="btn btn-primary" href="' . e(url('users/form.php')) . '">' . e(t('+ Add user', '+ Add user')) . '</a>');
?>
<div class="table-wrap"><table class="table stack"><thead><tr><th><?= e(t('Name', 'Name')) ?></th><th><?= e(t('Username', 'Username')) ?></th><th><?= e(t('Email', 'Email')) ?></th><th><?= e(t('Phone', 'Phone')) ?></th><th><?= e(t('Role', 'Role')) ?></th><th><?= e(t('Last login', 'Last login')) ?></th><th><?= e(t('Status', 'Status')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($rows as $u): ?><tr>
  <td><strong><?= e($u['full_name']) ?></strong></td>
  <td><?= e($u['username']) ?></td>
  <td><?= e($u['email']) ?></td>
  <td class="nowrap"><?= e(!empty($u['phone']) ? $u['phone'] : '—') ?></td>
  <td><?= e(t($u['role_label'], $u['role_label'])) ?></td>
  <td class="nowrap"><?= e(fmt_datetime($u['last_login_at'])) ?></td>
  <td><?= $u['is_active'] ? badge('Active') : badge('Inactive') ?></td>
  <td class="nowrap">
    <a class="btn btn-ghost btn-sm" href="<?= e(url('users/form.php?id=' . $u['id'])) ?>"><?= e(t('Edit', 'Edit')) ?></a>
    <?php if ((int) $u['id'] !== (int) $me['id']): ?>
      <form method="post" action="<?= e(url('users/index.php')) ?>" class="inline-form" data-confirm="<?= e(t('Remove user ' . $u['username'] . '?', 'Remove user ' . $u['username'] . '?')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
        <button class="btn btn-danger btn-sm" type="submit"><?= e(t('Delete', 'Delete')) ?></button>
      </form>
    <?php endif; ?>
  </td>
</tr><?php endforeach; ?>
</tbody></table></div>
<?php ui_footer();
