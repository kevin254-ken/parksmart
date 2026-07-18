<?php
require_once __DIR__ . '/includes/config.php';
requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'add') {
        $username = sanitize(isset($_POST['username']) ? $_POST['username'] : '');
        $fullName = sanitize(isset($_POST['full_name']) ? $_POST['full_name'] : '');
        $role     = sanitize(isset($_POST['role']) ? $_POST['role'] : 'operator');
        $password = isset($_POST['password']) ? $_POST['password'] : '';

        if (!$username || !$fullName || !$password) {
            redirect(BASE_URL . '/users.php', 'All fields are required.', 'error');
        }
        if (!in_array($role, ['admin', 'operator'])) $role = 'operator';

        $stmt = $db->prepare("SELECT id FROM users WHERE username=?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            redirect(BASE_URL . '/users.php', 'That username is already taken.', 'error');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO users (username, password, full_name, role) VALUES (?,?,?,?)");
        $stmt->execute([$username, $hash, $fullName, $role]);
        logActivity('USER_ADDED', "Added user $username ($role)");
        redirect(BASE_URL . '/users.php', "User '$username' added successfully.", 'success');

    } elseif ($action === 'reset_password') {
        $userId   = (int)(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        if (!$password || strlen($password) < 4) {
            redirect(BASE_URL . '/users.php', 'Password must be at least 4 characters.', 'error');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET password=? WHERE id=?");
        $stmt->execute([$hash, $userId]);
        logActivity('PASSWORD_RESET', "Reset password for user #$userId");
        redirect(BASE_URL . '/users.php', 'Password reset successfully.', 'success');

    } elseif ($action === 'update_role') {
        $userId = (int)(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $role   = sanitize(isset($_POST['role']) ? $_POST['role'] : 'operator');
        if (!in_array($role, ['admin', 'operator'])) $role = 'operator';
        if ($userId === (int)$_SESSION['user_id'] && $role !== 'admin') {
            redirect(BASE_URL . '/users.php', 'You cannot remove your own admin access.', 'error');
        }
        $stmt = $db->prepare("UPDATE users SET role=? WHERE id=?");
        $stmt->execute([$role, $userId]);
        logActivity('ROLE_UPDATED', "Set user #$userId role to $role");
        redirect(BASE_URL . '/users.php', 'User role updated.', 'success');

    } elseif ($action === 'delete') {
        $userId = (int)(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        if ($userId === (int)$_SESSION['user_id']) {
            redirect(BASE_URL . '/users.php', 'You cannot delete your own account.', 'error');
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM tickets WHERE issued_by=?");
        $stmt->execute([$userId]);
        if ((int)$stmt->fetchColumn() > 0) {
            redirect(BASE_URL . '/users.php', 'Cannot delete: this user has issued tickets on record. Consider keeping the account inactive instead.', 'error');
        }
        $stmt = $db->prepare("DELETE FROM users WHERE id=?");
        $stmt->execute([$userId]);
        logActivity('USER_DELETED', "Deleted user #$userId");
        redirect(BASE_URL . '/users.php', 'User deleted.', 'success');
    }
}

$users = $db->query("SELECT u.*, (SELECT COUNT(*) FROM tickets WHERE issued_by=u.id) as ticket_count FROM users u ORDER BY u.id")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-people me-2 text-primary"></i>Manage Staff</h1>
        <p class="page-subtitle">Add and manage admin and operator accounts.</p>
    </div>
    <div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="bi bi-person-plus me-1"></i>Add User
        </button>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr><th>Username</th><th>Full Name</th><th>Role</th><th>Tickets Issued</th><th>Created</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="user-avatar" style="background:var(--primary)"><?= strtoupper(substr($u['username'],0,1)) ?></div>
                            <strong><?= sanitize($u['username']) ?></strong>
                            <?php if ($u['id'] === (int)$_SESSION['user_id']): ?><span class="badge bg-secondary">You</span><?php endif; ?>
                        </div>
                    </td>
                    <td><?= sanitize($u['full_name']) ?></td>
                    <td>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="update_role">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <select name="role" class="form-select form-select-sm" style="width:auto;display:inline-block;" onchange="this.form.submit()"
                                <?= $u['id'] === (int)$_SESSION['user_id'] ? 'disabled title="You cannot change your own role"' : '' ?>>
                                <option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Admin</option>
                                <option value="operator" <?= $u['role']==='operator'?'selected':'' ?>>Operator</option>
                            </select>
                        </form>
                    </td>
                    <td><?= $u['ticket_count'] ?></td>
                    <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#resetModal<?= $u['id'] ?>" title="Reset Password">
                            <i class="bi bi-key"></i>
                        </button>
                        <?php if ($u['id'] !== (int)$_SESSION['user_id']): ?>
                        <form method="POST" class="d-inline" data-confirm="Delete user '<?= sanitize($u['username']) ?>'? This cannot be undone.">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>

                
                <div class="modal fade" id="resetModal<?= $u['id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST">
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title"><i class="bi bi-key me-2"></i>Reset Password &mdash; <?= sanitize($u['username']) ?></h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <label class="form-label">New Password</label>
                                    <input type="password" name="password" class="form-control" minlength="4" required>
                                    <p class="text-muted small mt-2 mb-0">Minimum 4 characters.</p>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Reset Password</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i>Add Staff Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-select">
                            <option value="operator">Operator</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" minlength="4" required>
                        <p class="text-muted small mt-2 mb-0">Minimum 4 characters.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
