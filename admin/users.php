<?php
require_once 'includes/header.php';

$success = getFlash('success') ?? '';
$error = '';

// Add new admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_admin' && $db) {
    $name = sanitize($_POST['name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $username = sanitize($_POST['username'] ?? '');
    $role = in_array($_POST['role'] ?? 'admin', ['admin', 'superadmin'], true) ? $_POST['role'] : 'admin';
    $password = $_POST['password'] ?? '';

    if (empty($name) || empty($email) || empty($username) || strlen($password) < 6) {
        $error = "All fields are required and password must be at least 6 characters.";
    } else {
        $stmt = $db->prepare("SELECT id FROM admins WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $error = "Username or email already exists.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $db->prepare("INSERT INTO admins (name, email, username, password, role) VALUES (?, ?, ?, ?, ?)");
            if ($ins->execute([$name, $email, $username, $hash, $role])) {
                setFlash('success', "Admin '{$username}' added.");
                redirect('users.php');
            } else {
                $error = "Failed to create admin user.";
            }
        }
    }
}

// Change own password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password' && $db) {
    $newPass = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';
    if (strlen($newPass) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($newPass !== $confirmPass) {
        $error = "Passwords do not match.";
    } else {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $upd = $db->prepare("UPDATE admins SET password = ? WHERE id = ?");
        if ($upd->execute([$hash, intval($_SESSION['admin_id'])])) {
            setFlash('success', "Your password has been updated.");
            redirect('users.php');
        }
    }
}

// Delete admin (cannot delete self)
if (isset($_GET['delete']) && $db) {
    $delId = intval($_GET['delete']);
    if ($delId !== intval($_SESSION['admin_id'])) {
        $db->prepare("DELETE FROM admins WHERE id = ?")->execute([$delId]);
        setFlash('success', 'Admin account removed.');
    }
    redirect('users.php');
}

$admins = $db ? $db->query("SELECT id, name, email, username, role, created_at FROM admins ORDER BY created_at DESC")->fetchAll() : [];
?>

<div class="content-header">
  <div class="container-fluid">
    <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-user-shield text-warning mr-2"></i>Admin Users &amp; Security</h1>
  </div>
</div>

<section class="content"><div class="container-fluid">
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fas fa-check-circle mr-1"></i> <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-lg-5 mb-4">
            <div class="card card-dark shadow-sm mb-4">
                <div class="card-header"><h3 class="card-title">Add Admin Account</h3></div>
                <form method="POST">
                    <input type="hidden" name="action" value="add_admin">
                    <div class="card-body">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="row">
                            <div class="col-6 form-group">
                                <label>Username</label>
                                <input type="text" name="username" class="form-control" required>
                            </div>
                            <div class="col-6 form-group">
                                <label>Role</label>
                                <select name="role" class="form-control">
                                    <option value="admin">Admin</option>
                                    <option value="superadmin">Superadmin</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group mb-0">
                            <label>Password <small class="text-muted">(min 6 chars)</small></label>
                            <input type="password" name="password" class="form-control" minlength="6" required>
                        </div>
                    </div>
                    <div class="card-footer bg-white text-right">
                        <button type="submit" class="btn btn-gold"><i class="fas fa-user-plus mr-1"></i> Create Admin</button>
                    </div>
                </form>
            </div>

            <div class="card card-secondary shadow-sm">
                <div class="card-header"><h3 class="card-title">Change My Password</h3></div>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="card-body">
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <div class="form-group mb-0">
                            <label>Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                        </div>
                    </div>
                    <div class="card-footer bg-white text-right">
                        <button type="submit" class="btn btn-dark"><i class="fas fa-key mr-1"></i> Update Password</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white"><h3 class="card-title font-weight-bold">Registered Administrators</h3></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Role</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($admins as $adm): ?>
                                <tr>
                                    <td>
                                        <div class="font-weight-bold"><?php echo htmlspecialchars($adm['name']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($adm['email']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($adm['username']); ?></td>
                                    <td><span class="badge badge-info text-uppercase"><?php echo htmlspecialchars($adm['role']); ?></span></td>
                                    <td>
                                        <?php if (intval($adm['id']) !== intval($_SESSION['admin_id'])): ?>
                                            <a href="users.php?delete=<?php echo $adm['id']; ?>" class="btn btn-xs btn-outline-danger" onclick="return confirm('Remove this admin?');"><i class="fas fa-trash"></i></a>
                                        <?php else: ?>
                                            <span class="badge badge-success">You</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div></section>
<?php require_once 'includes/footer.php'; ?>
