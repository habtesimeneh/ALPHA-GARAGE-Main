<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_once APP_ROOT . '/app/views/layout.php';
$user = require_login(true);

$errors = [];
$avatarErrors = [];
if (is_post()) {
    $action = post('action', 'password');
    if ($action === 'upload_avatar') {
        if (empty($_FILES['avatar']) || ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $avatarErrors['avatar'] = t('Please choose an image file (JPG, PNG, or WEBP, max 2 MB).', 'Please choose an image file (JPG, PNG, or WEBP, max 2 MB).');
        } else {
            $tmp = (string) $_FILES['avatar']['tmp_name'];
            $size = (int) ($_FILES['avatar']['size'] ?? 0);
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? (string) finfo_file($finfo, $tmp) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if ($size <= 0 || $size > 2 * 1024 * 1024) {
                $avatarErrors['avatar'] = t('Image must be 2 MB or smaller.', 'Image must be 2 MB or smaller.');
            } elseif (!isset($extMap[$mime]) || @getimagesize($tmp) === false) {
                $avatarErrors['avatar'] = t('Only valid JPG, PNG, or WEBP images are allowed.', 'Only valid JPG, PNG, or WEBP images are allowed.');
            } else {
                $avatarDir = storage_path('uploads/avatars');
                if (!is_dir($avatarDir) && !@mkdir($avatarDir, 0755, true) && !is_dir($avatarDir)) {
                    $avatarErrors['avatar'] = t('Could not prepare upload directory.', 'Could not prepare upload directory.');
                } else {
                    $newFilename = 'avatar_' . (int) $user['id'] . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
                    $dest = $avatarDir . DIRECTORY_SEPARATOR . $newFilename;
                    if (!move_uploaded_file($tmp, $dest)) {
                        $avatarErrors['avatar'] = t('Failed to save uploaded image.', 'Failed to save uploaded image.');
                    } else {
                        $realDir = realpath($avatarDir);
                        $oldFiles = glob($avatarDir . '/avatar_' . (int) $user['id'] . '*.*') ?: [];
                        foreach ($oldFiles as $oldPath) {
                            $realOld = $realDir !== false ? realpath($oldPath) : false;
                            if ($realDir !== false && $realOld !== false && str_starts_with($realOld, $realDir) && basename($realOld) !== $newFilename && is_file($realOld)) {
                                @unlink($realOld);
                            }
                        }
                        if (user_avatar_supported()) {
                            Database::run('UPDATE users SET avatar_path = ? WHERE id = ?', [$newFilename, $user['id']]);
                        }
                        AuditLogger::log('avatar_updated', 'users', (int) $user['id'], null, ['avatar' => $newFilename]);
                        flash('success', t('Profile picture updated.', 'Profile picture updated.'));
                        redirect('profile.php');
                    }
                }
            }
        }
    } elseif ($action === 'remove_avatar') {
        $avatarDir = storage_path('uploads/avatars');
        $realDir = realpath($avatarDir);
        foreach (glob($avatarDir . '/avatar_' . (int) $user['id'] . '*.*') ?: [] as $oldPath) {
            $realOld = $realDir !== false ? realpath($oldPath) : false;
            if ($realDir !== false && $realOld !== false && str_starts_with($realOld, $realDir) && is_file($realOld)) {
                @unlink($realOld);
            }
        }
        if (user_avatar_supported()) {
            Database::run('UPDATE users SET avatar_path = NULL WHERE id = ?', [$user['id']]);
        }
        AuditLogger::log('avatar_removed', 'users', (int) $user['id'], null, null);
        flash('success', t('Profile picture removed.', 'Profile picture removed.'));
        redirect('profile.php');
    } else {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $row = Database::one('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        if (!password_verify($current, $row['password_hash'])) { $errors['current_password'] = t('Current password is incorrect.', 'Current password is incorrect.'); }
        if ($new !== (string) ($_POST['confirm_password'] ?? '')) { $errors['confirm_password'] = t('Passwords do not match.', 'Passwords do not match.'); }
        if ($p = AuthService::passwordProblems($new, $user['username'])) { $errors['new_password'] = t('Password needs: ', 'Password needs: ') . implode(', ', $p) . '.'; }
        if (!$errors && password_verify($new, $row['password_hash'])) { $errors['new_password'] = t('Choose a password you have not used before.', 'Choose a password you have not used before.'); }
        if (!$errors) {
            Database::transaction(function () use ($user, $new) {
                Database::run('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [AuthService::hash($new), $user['id']]);
                AuthService::bumpSessionVersion((int) $user['id']);
                AuditLogger::log('password_changed', 'users', (int) $user['id'], null, ['by' => 'self']);   // never logs the password itself
            });
            // Keep this device signed in; every other device's session version no longer matches.
            $_SESSION['sv'] = AuthService::sessionVersionFor((int) $user['id']);
            // PHASE3-F04: a password change revokes any persistent remember-me session.
            AuthService::clearRememberForCurrentUser();
            session_regenerate_id(true);
            flash('success', t('Password updated.', 'Password updated.'));
            redirect($user['role_name'] === 'customer' ? 'customer.php' : 'dashboard.php');
        } else {
            AuditLogger::logSafe('password_change_failed', 'users', (int) $user['id'], null, ['fields' => array_keys($errors)], 'failure');
        }
    }
}
ui_header(t('My profile', 'My profile'), '');
page_header(t('My profile', 'My profile'), t('Account details, profile photo and password', 'Account details, profile photo and password'));
?>
<div class="grid grid-2">
  <div class="card"><h3><?= e(t('Account', 'Account')) ?></h3>
    <div class="profile-avatar-section">
      <?= user_avatar_html($user, 'avatar-lg') ?>
      <div class="profile-avatar-forms">
        <form method="post" enctype="multipart/form-data" class="profile-avatar-upload-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="upload_avatar">
          <div class="field<?= !empty($avatarErrors['avatar']) ? ' has-error' : '' ?>">
            <label for="f_avatar"><?= e(t('Profile picture (JPG, PNG, WEBP, max 2 MB)', 'Profile picture (JPG, PNG, WEBP, max 2 MB)')) ?></label>
            <input class="input" id="f_avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" required>
            <?php if (!empty($avatarErrors['avatar'])): ?><div class="field-error"><?= e($avatarErrors['avatar']) ?></div><?php endif; ?>
          </div>
          <div class="profile-avatar-actions">
            <button class="btn btn-primary btn-sm" type="submit"><?= e(t('Upload photo', 'Upload photo')) ?></button>
          </div>
        </form>
        <?php if (user_avatar_url($user) !== null): ?>
        <form method="post" class="profile-avatar-remove-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="remove_avatar">
          <button class="btn btn-ghost btn-sm" type="submit"><?= e(t('Remove photo', 'Remove photo')) ?></button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <dl class="kv"><dt><?= e(t('Full Name', 'Name')) ?></dt><dd><?= e($user['full_name']) ?></dd><dt><?= e(t('Username', 'Username')) ?></dt><dd><?= e($user['username']) ?></dd><dt><?= e(t('Email', 'Email')) ?></dt><dd><?= e($user['email']) ?></dd><dt><?= e(t('Role', 'Role')) ?></dt><dd><?= e(t($user['role_label'], $user['role_label'])) ?></dd></dl>
  </div>
  <div class="card"><h3><?= e(t('Change password', 'Change password')) ?></h3>
    <?php if ($user['must_change_password']): ?><div class="alert alert-warn"><?= e(t('You must choose a new password before you can continue.', 'You must choose a new password before you can continue.')) ?></div><?php endif; ?>
    <form method="post" data-validate autocomplete="off"><?= csrf_field() ?>
      <?php form_input('current_password', t('Current password', 'Current password'), '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']); ?>
      <?php form_input('new_password', t('New password', 'New password'), '', $errors, ['type' => 'password', 'required' => true, 'minlength' => 10, 'autocomplete' => 'new-password', 'data-strength' => 'pw-hint']); ?>
      <p class="muted small" id="pw-hint"></p>
      <?php form_input('confirm_password', t('Confirm new password', 'Confirm new password'), '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'data-match' => '#f_new_password']); ?>
      <button class="btn btn-primary" type="submit"><?= e(t('Update password', 'Update password')) ?></button>
    </form>
  </div>
</div>
<?php ui_footer();
