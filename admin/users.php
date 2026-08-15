<?php
session_start();
require '../security.php';
require '../db.php';
require '../audit.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
}

// Delete user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $delId = (int)$_POST['user_id'];
    if ($delId !== $_SESSION['user_id']) {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$delId]);
        $success = "User deleted successfully.";
        audit_log($pdo, 'admin_user_deleted', ['deleted_user_id' => $delId]);
    }
}

// Change role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_role'])) {
    $uid  = (int)$_POST['user_id'];
    $role = $_POST['new_role'];
    if (in_array($role, ['user','organizer','admin'])) {
        $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$role, $uid]);
        $success = "User role updated.";
        audit_log($pdo, 'admin_user_role_changed', ['target_user_id' => $uid, 'new_role' => $role]);
    }
}

// Toggle plan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_plan'])) {
    $uid  = (int)$_POST['user_id'];
    $plan = $_POST['current_plan'] === 'free' ? 'pro' : 'free';
    $pdo->prepare("UPDATE users SET plan = ? WHERE id = ?")->execute([$plan, $uid]);
    $success = "User plan updated.";
    audit_log($pdo, 'admin_user_plan_toggled', ['target_user_id' => $uid, 'new_plan' => $plan]);
}

// Filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$role   = isset($_GET['role'])   ? $_GET['role'] : '';

$query  = "SELECT * FROM users WHERE 1=1";
$params = [];
if ($search) { $query .= " AND (name LIKE ? OR email LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($role)   { $query .= " AND role = ?"; $params[] = $role; }
$query .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Users — HackMatch Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background:#07090f; color:#f0f2f8; font-family:'DM Sans',sans-serif; min-height:100vh; display:flex; }
        .sidebar { width:240px; background:#0f1420; border-right:1px solid rgba(255,255,255,0.07); min-height:100vh; padding:24px 0; flex-shrink:0; position:fixed; top:0; left:0; bottom:0; }
        .sidebar-brand { padding:0 24px 32px; font-family:'Syne',sans-serif; font-size:18px; font-weight:800; display:flex; align-items:center; gap:10px; border-bottom:1px solid rgba(255,255,255,0.07); margin-bottom:16px; }
        .sidebar-icon { width:34px; height:34px; background:linear-gradient(135deg,#4f7cff,#7c3aed); border-radius:9px; display:flex; align-items:center; justify-content:center; font-size:16px; }
        .nav-item { display:flex; align-items:center; gap:12px; padding:11px 24px; color:#6b7590; font-size:14px; text-decoration:none; transition:all 0.15s; }
        .nav-item:hover,.nav-item.active { background:rgba(79,124,255,0.08); color:#f0f2f8; border-right:2px solid #4f7cff; }
        .nav-item i { font-size:16px; }
        .nav-section { font-size:10px; text-transform:uppercase; letter-spacing:1.2px; color:#3d4460; padding:16px 24px 8px; font-weight:600; }
        .main { margin-left:240px; flex:1; padding:32px; }
        .topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:28px; }
        .topbar h4 { font-family:'Syne',sans-serif; font-size:22px; font-weight:800; margin:0; }
        .section-card { background:#0f1420; border:1px solid rgba(255,255,255,0.07); border-radius:14px; overflow:hidden; }
        .section-header { padding:18px 24px; border-bottom:1px solid rgba(255,255,255,0.07); display:flex; justify-content:space-between; align-items:center; }
        .section-header h6 { font-family:'Syne',sans-serif; font-size:15px; font-weight:700; margin:0; }
        .filter-bar { padding:16px 24px; border-bottom:1px solid rgba(255,255,255,0.07); display:flex; gap:10px; }
        .filter-bar input, .filter-bar select { background:#161c2d; border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:8px 14px; font-size:13px; color:#f0f2f8; outline:none; }
        .filter-bar input::placeholder { color:#6b7590; }
        .filter-bar button { background:linear-gradient(135deg,#4f7cff,#6366f1); border:none; border-radius:8px; color:#fff; padding:8px 18px; font-size:13px; font-weight:600; cursor:pointer; }
        table { width:100%; border-collapse:collapse; }
        th { padding:12px 24px; font-size:11px; text-transform:uppercase; letter-spacing:0.8px; color:#6b7590; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.05); text-align:left; }
        td { padding:14px 24px; font-size:13px; border-bottom:1px solid rgba(255,255,255,0.04); vertical-align:middle; }
        tr:last-child td { border-bottom:none; }
        tr:hover td { background:rgba(255,255,255,0.02); }
        .avatar { width:32px; height:32px; border-radius:50%; background:linear-gradient(135deg,#4f7cff,#7c3aed); display:flex; align-items:center; justify-content:center; color:#fff; font-size:12px; font-weight:700; flex-shrink:0; }
        .badge-role-user  { background:rgba(79,124,255,0.15); color:#7ca9ff; font-size:10px; padding:2px 8px; border-radius:20px; font-weight:600; }
        .badge-role-org   { background:rgba(16,185,129,0.15); color:#34d399; font-size:10px; padding:2px 8px; border-radius:20px; font-weight:600; }
        .badge-role-admin { background:rgba(124,58,237,0.15); color:#a78bfa; font-size:10px; padding:2px 8px; border-radius:20px; font-weight:600; }
        .badge-pro  { background:rgba(245,158,11,0.15); color:#fbbf24; font-size:10px; padding:2px 8px; border-radius:20px; font-weight:600; cursor:pointer; }
        .badge-free { background:rgba(255,255,255,0.05); color:#6b7590; font-size:10px; padding:2px 8px; border-radius:20px; font-weight:600; cursor:pointer; }
        .btn-del { background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.2); color:#f87171; font-size:11px; padding:3px 10px; border-radius:6px; cursor:pointer; transition:all 0.15s; }
        .btn-del:hover { background:rgba(239,68,68,0.2); }
        select.role-sel { background:#161c2d; border:1px solid rgba(255,255,255,0.08); border-radius:6px; color:#f0f2f8; font-size:11px; padding:3px 6px; cursor:pointer; }
        .alert-success-dark { background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:#34d399; border-radius:10px; padding:12px 18px; font-size:13px; margin-bottom:20px; }
    </style>`r`n
</head>
<body>

<div class="sidebar">
    <div class="sidebar-brand">
        <div class="sidebar-icon">🚀</div> HackMatch
    </div>
    <div class="nav-section">Overview</div>
    <a class="nav-item" href="dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a>
    <a class="nav-item" href="../hackathons.php"><i class="bi bi-trophy"></i> Hackathons</a>
    <div class="nav-section">Management</div>
    <a class="nav-item active" href="users.php"><i class="bi bi-people"></i> Users</a>
    <a class="nav-item" href="activity-logs.php"><i class="bi bi-journal-text"></i> Activity Logs</a>
    <a class="nav-item" href="../hackathons.php"><i class="bi bi-calendar-event"></i> Events</a>
    <div class="nav-section">Platform</div>
    <a class="nav-item" href="../pricing.php"><i class="bi bi-credit-card"></i> Pricing</a>
    <a class="nav-item" href="../index.php" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View Site</a>
    <a class="nav-item" href="../logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
</div>

<div class="main">
    <div class="topbar">
        <div>
            <h4>Manage Users</h4>
            <p style="color:#6b7590;font-size:13px;margin-top:4px;"><?= count($users) ?> users found</p>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert-success-dark"><i class="bi bi-check-circle me-2"></i><?= $success ?></div>
    <?php endif; ?>

    <div class="section-card">
        <div class="section-header">
            <h6><i class="bi bi-people me-2"></i>All Users</h6>
        </div>

        <!-- Filter Bar -->
        <form method="GET" class="filter-bar">
            <input type="text" name="search" placeholder="Search name or email..." value="<?= htmlspecialchars($search) ?>">
            <select name="role">
                <option value="">All Roles</option>
                <option value="user"      <?= $role==='user'?'selected':'' ?>>Participant</option>
                <option value="organizer" <?= $role==='organizer'?'selected':'' ?>>Organizer</option>
                <option value="admin"     <?= $role==='admin'?'selected':'' ?>>Admin</option>
            </select>
            <button type="submit">Filter</button>
            <a href="users.php" style="color:#6b7590;text-decoration:none;font-size:13px;padding:8px;">Reset</a>
        </form>

        <table>
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Plan</th>
                    <th>Joined</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($users as $u): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div class="avatar"><?= strtoupper(substr($u['name'],0,1)) ?></div>
                            <div>
                                <div style="font-weight:500;"><?= htmlspecialchars($u['name']) ?></div>
                                <div style="font-size:11px;color:#6b7590;"><?= htmlspecialchars($u['email']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <?php if ($u['role'] !== 'admin'): ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <select name="new_role" class="role-sel" onchange="this.form.submit()">
                                <option value="user"      <?= $u['role']==='user'?'selected':'' ?>>Participant</option>
                                <option value="organizer" <?= $u['role']==='organizer'?'selected':'' ?>>Organizer</option>
                                <option value="admin"     <?= $u['role']==='admin'?'selected':'' ?>>Admin</option>
                            </select>
                            <input type="hidden" name="change_role" value="1">
                        </form>
                        <?php else: ?>
                            <span class="badge-role-admin">Admin</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="current_plan" value="<?= $u['plan'] ?>">
                            <button name="toggle_plan" class="badge-<?= $u['plan'] ?>" title="Click to toggle">
                                <?= $u['plan'] === 'pro' ? '⭐ Pro' : 'Free' ?>
                            </button>
                        </form>
                    </td>
                    <td style="color:#6b7590;font-size:12px;"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    <td>
                        <?php if ($u['role'] !== 'admin'): ?>
                        <form method="POST" onsubmit="return confirm('Permanently delete this user?')">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button name="delete_user" class="btn-del"><i class="bi bi-trash"></i> Delete</button>
                        </form>
                        <?php else: ?>
                            <span style="color:#3d4460;font-size:11px;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>



