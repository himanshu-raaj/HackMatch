<?php
session_start();
require '../security.php';
require '../db.php';
require '../audit.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// ── Stats
$totalUsers      = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$totalOrganizers = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'organizer'")->fetchColumn();
$totalHackathons = $pdo->query("SELECT COUNT(*) FROM hackathons")->fetchColumn();
$totalTeams      = $pdo->query("SELECT COUNT(*) FROM teams")->fetchColumn();
$proUsers        = $pdo->query("SELECT COUNT(*) FROM users WHERE plan = 'pro'")->fetchColumn();
$totalRevenue    = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'success'")->fetchColumn();
$pendingPayments = $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();

// Recent users
$recentUsers = $pdo->query("SELECT id, name, email, role, plan, created_at FROM users ORDER BY created_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);

// Recent hackathons
$recentHackathons = $pdo->query("
    SELECT h.*, u.name as organizer_name,
    (SELECT COUNT(*) FROM hackathon_registrations WHERE hackathon_id = h.id) as reg_count
    FROM hackathons h JOIN users u ON h.organizer_id = u.id
    ORDER BY h.created_at DESC LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

// Recent payments
$recentPayments = $pdo->query("
    SELECT p.*, u.name as user_name
    FROM payments p JOIN users u ON p.user_id = u.id
    ORDER BY p.paid_at DESC LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

// Handle user ban/delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    verify_csrf_or_die();

    $delId = (int)$_POST['user_id'];
    if ($delId !== $_SESSION['user_id']) {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$delId]);
        audit_log($pdo, 'admin_user_deleted', ['deleted_user_id' => $delId, 'source' => 'admin_dashboard']);
        header("Location: dashboard.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard — HackMatch</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    
    
    <style>
        :root {
            --bg: #f5f7fb;
            --panel: #ffffff;
            --line: #d6ddeb;
            --text: #1f2530;
            --muted: #667085;
            --primary: #2f5fc4;
            --primary-dark: #244ea3;
            --success: #1f8b4c;
            --warn: #b7791f;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            font-family: 'DM Sans', 'Segoe UI', sans-serif;
            background: var(--bg);
            color: var(--text);
        }

        .sidebar {
            width: 236px;
            background: #fff;
            border-right: 1px solid var(--line);
            min-height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            padding-top: 18px;
        }

        .sidebar-brand {
            padding: 0 16px 20px;
            border-bottom: 1px solid var(--line);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 18px;
            font-family: 'Syne', sans-serif;
            font-weight: 700;
        }

        .sidebar-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: var(--primary);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .nav-section {
            font-size: 11px;
            color: var(--muted);
            text-transform: uppercase;
            padding: 14px 16px 6px;
            font-weight: 700;
            letter-spacing: 0.4px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 16px;
            color: #344054;
            text-decoration: none;
            font-size: 14px;
            border-right: 2px solid transparent;
            transition: background 0.15s ease;
        }

        .nav-item:hover,
        .nav-item.active {
            background: #edf3ff;
            color: var(--primary);
            border-right-color: var(--primary);
        }

        .main {
            margin-left: 236px;
            flex: 1;
            padding: 22px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }

        .topbar h4 {
            margin: 0;
            font-family: 'Syne', sans-serif;
            font-size: 24px;
            font-weight: 700;
        }

        .admin-pill {
            border: 1px solid #cfe0fb;
            background: #edf3ff;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            color: #2f5fc4;
            font-weight: 600;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 18px;
        }

        .stat-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 14px;
            box-shadow: 0 3px 10px rgba(17, 32, 66, 0.06);
        }

        .icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 10px;
            font-size: 16px;
        }

        .icon-blue { background: #e9f2ff; color: var(--primary); }
        .icon-purple { background: #eee8fc; color: #6f42c1; }
        .icon-green { background: #e7f6ee; color: var(--success); }
        .icon-amber { background: #fff3dc; color: var(--warn); }

        .num {
            font-size: 22px;
            font-weight: 700;
        }

        .label {
            color: var(--muted);
            font-size: 12px;
            margin-top: 3px;
        }

        .section-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 10px;
            margin-bottom: 16px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(17, 32, 66, 0.06);
        }

        .section-header {
            padding: 12px 16px;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f9fbff;
        }

        .section-header h6 {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            font-family: 'Syne', sans-serif;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 10px 12px;
            border-bottom: 1px solid #ebf0f8;
            text-align: left;
            font-size: 13px;
            vertical-align: middle;
        }

        th {
            font-size: 11px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            background: #fcfdff;
        }

        tr:last-child td { border-bottom: 0; }

        .badge-role-user,
        .badge-role-org,
        .badge-role-admin,
        .badge-pro,
        .badge-free,
        .status-upcoming,
        .status-active,
        .status-completed {
            font-size: 10px;
            padding: 3px 8px;
            border-radius: 12px;
            font-weight: 700;
        }

        .badge-role-user { background: #e9f2ff; color: var(--primary); }
        .badge-role-org { background: #e7f6ee; color: var(--success); }
        .badge-role-admin { background: #eee8fc; color: #6f42c1; }
        .badge-pro { background: #fff3dc; color: var(--warn); }
        .badge-free { background: #edf0f5; color: #5f6c80; }

        .status-upcoming { background: #e9f2ff; color: var(--primary); }
        .status-active { background: #e7f6ee; color: var(--success); }
        .status-completed { background: #edf0f5; color: #5f6c80; }

        .pay-success { color: var(--success); font-weight: 700; font-size: 11px; }
        .pay-pending { color: var(--warn); font-weight: 700; font-size: 11px; }

        .btn-del {
            border: 1px solid #d95555;
            color: #d95555;
            background: #fff;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 11px;
        }

        .btn-del:hover { background: #d95555; color: #fff; }

        .revenue-big {
            font-size: 32px;
            font-family: 'Syne', sans-serif;
            font-weight: 700;
            color: var(--success);
        }

        @media (max-width: 1100px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @media (max-width: 820px) {
            body { display: block; }

            .sidebar {
                position: static;
                width: 100%;
                min-height: auto;
                border-right: 0;
                border-bottom: 1px solid var(--line);
            }

            .main {
                margin-left: 0;
                padding: 14px;
            }

            .topbar {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }

            .stats-grid,
            .stats-grid[style] { grid-template-columns: 1fr !important; }

            th,
            td {
                font-size: 12px;
                padding: 8px;
            }
        }
    </style>`r`n



</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
    <div class="sidebar-brand">
        <div class="sidebar-icon">🚀</div>
        HackMatch
    </div>

    <div class="nav-section">Overview</div>
    <a class="nav-item active" href="dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a>
    <a class="nav-item" href="../hackathons.php"><i class="bi bi-trophy"></i> Hackathons</a>

    <div class="nav-section">Management</div>
    <a class="nav-item" href="users.php"><i class="bi bi-people"></i> Users</a>
    <a class="nav-item" href="activity-logs.php"><i class="bi bi-journal-text"></i> Activity Logs</a>
    <a class="nav-item" href="../hackathons.php"><i class="bi bi-calendar-event"></i> Events</a>

    <div class="nav-section">Platform</div>
    <a class="nav-item" href="../pricing.php"><i class="bi bi-credit-card"></i> Pricing</a>
    <a class="nav-item" href="../index.php" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View Site</a>
    <a class="nav-item" href="../logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
</div>

<!-- Main Content -->
<div class="main">

    <!-- Top Bar -->
    <div class="topbar">
        <div>
            <h4>Admin Dashboard</h4>
            <p style="color:#667085;font-size:13px;margin-top:4px;">Platform overview and management</p>
        </div>
        <span class="admin-pill"><i class="bi bi-shield-check me-1"></i> Admin Access</span>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="icon icon-blue"><i class="bi bi-people"></i></div>
            <div class="num"><?= $totalUsers ?></div>
            <div class="label">Total Participants</div>
        </div>
        <div class="stat-card">
            <div class="icon icon-purple"><i class="bi bi-trophy"></i></div>
            <div class="num"><?= $totalHackathons ?></div>
            <div class="label">Hackathons Listed</div>
        </div>
        <div class="stat-card">
            <div class="icon icon-green"><i class="bi bi-currency-rupee"></i></div>
            <div class="num">₹<?= number_format($totalRevenue, 0) ?></div>
            <div class="label">Total Revenue</div>
        </div>
        <div class="stat-card">
            <div class="icon icon-amber"><i class="bi bi-star"></i></div>
            <div class="num"><?= $proUsers ?></div>
            <div class="label">Pro Subscribers</div>
        </div>
    </div>

    <!-- Secondary Stats -->
    <div class="stats-grid" style="grid-template-columns:repeat(3,1fr); margin-bottom:28px;">
        <div class="stat-card" style="display:flex;align-items:center;gap:16px;">
            <div class="icon icon-blue" style="margin:0;flex-shrink:0;"><i class="bi bi-building"></i></div>
            <div>
                <div class="num" style="font-size:22px;"><?= $totalOrganizers ?></div>
                <div class="label">Organizers</div>
            </div>
        </div>
        <div class="stat-card" style="display:flex;align-items:center;gap:16px;">
            <div class="icon icon-green" style="margin:0;flex-shrink:0;"><i class="bi bi-diagram-3"></i></div>
            <div>
                <div class="num" style="font-size:22px;"><?= $totalTeams ?></div>
                <div class="label">Teams Formed</div>
            </div>
        </div>
        <div class="stat-card" style="display:flex;align-items:center;gap:16px;">
            <div class="icon icon-amber" style="margin:0;flex-shrink:0;"><i class="bi bi-clock-history"></i></div>
            <div>
                <div class="num" style="font-size:22px;"><?= $pendingPayments ?></div>
                <div class="label">Pending Payments</div>
            </div>
        </div>
    </div>

    <div class="row g-4">

        <!-- Recent Users -->
        <div class="col-md-7">
            <div class="section-card">
                <div class="section-header">
                    <h6><i class="bi bi-people me-2"></i>Recent Users</h6>
                    <a href="users.php" style="font-size:12px;color:#2f5fc4;text-decoration:none;font-weight:600;">View all →</a>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Plan</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($recentUsers as $u): ?>
                        <tr>
                            <td>
                                <div style="font-weight:500;"><?= htmlspecialchars($u['name']) ?></div>
                                <div style="font-size:11px;color:#6b7590;"><?= htmlspecialchars($u['email']) ?></div>
                            </td>
                            <td>
                                <span class="badge-role-<?= $u['role'] === 'organizer' ? 'org' : $u['role'] ?>">
                                    <?= ucfirst($u['role']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge-<?= $u['plan'] ?>"><?= ucfirst($u['plan']) ?></span>
                            </td>
                            <td>
                                <?php if ($u['role'] !== 'admin'): ?>
                                <form method="POST" onsubmit="return confirm('Delete this user?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button name="delete_user" class="btn-del"><i class="bi bi-trash"></i></button>
                                </form>
                                <?php else: ?>
                                <span style="color:#94a3b8;font-size:11px;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Revenue + Payments -->
        <div class="col-md-5">
            <!-- Revenue Summary -->
            <div class="section-card mb-4">
                <div class="section-header"><h6><i class="bi bi-graph-up me-2"></i>Revenue Summary</h6></div>
                <div style="padding:24px;">
                    <div class="revenue-big">₹<?= number_format($totalRevenue, 0) ?></div>
                    <div style="font-size:12px;color:#6b7590;margin-top:4px;">Total platform revenue</div>
                    <hr style="border-color:#e4eaf5;margin:16px 0;">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                        <div style="background:rgba(79,124,255,0.08);border-radius:10px;padding:12px;">
                            <div style="font-size:11px;color:#667085;margin-bottom:4px;">Pro Plans</div>
                            <div style="font-family:'Syne',sans-serif;font-weight:700;color:#2f5fc4;">
                                ₹<?= number_format($pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE type='pro_plan' AND status='success'")->fetchColumn(), 0) ?>
                            </div>
                        </div>
                        <div style="background:rgba(16,185,129,0.08);border-radius:10px;padding:12px;">
                            <div style="font-size:11px;color:#667085;margin-bottom:4px;">Listings</div>
                            <div style="font-family:'Syne',sans-serif;font-weight:700;color:#10b981;">
                                ₹<?= number_format($pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE type='hackathon_listing' AND status='success'")->fetchColumn(), 0) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Payments -->
            <div class="section-card">
                <div class="section-header"><h6><i class="bi bi-receipt me-2"></i>Recent Payments</h6></div>
                <table>
                    <thead><tr><th>User</th><th>Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach($recentPayments as $p): ?>
                        <tr>
                            <td>
                                <div style="font-weight:600;font-size:12px;"><?= htmlspecialchars($p['user_name']) ?></div>
                                <div style="font-size:10px;color:#667085;"><?= ucfirst(str_replace('_',' ',$p['type'])) ?></div>
                            </td>
                            <td style="font-family:'Syne',sans-serif;font-weight:700;">₹<?= number_format($p['amount'],0) ?></td>
                            <td><span class="pay-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($recentPayments)): ?>
                        <tr><td colspan="3" style="text-align:center;color:#667085;padding:20px;">No payments yet</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Hackathons -->
        <div class="col-12">
            <div class="section-card">
                <div class="section-header">
                    <h6><i class="bi bi-trophy me-2"></i>Recent Hackathons</h6>
                    <a href="../hackathons.php" style="font-size:12px;color:#2f5fc4;text-decoration:none;font-weight:600;">View all →</a>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Organizer</th>
                            <th>Date</th>
                            <th>Registrations</th>
                            <th>Fee</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($recentHackathons as $h): ?>
                        <tr>
                            <td style="font-weight:500;"><?= htmlspecialchars($h['title']) ?></td>
                            <td style="color:#667085;"><?= htmlspecialchars($h['organizer_name']) ?></td>
                            <td style="color:#667085;font-size:12px;"><?= date('d M Y', strtotime($h['start_date'])) ?></td>
                            <td style="font-family:'Syne',sans-serif;font-weight:700;color:#2f5fc4;"><?= $h['reg_count'] ?></td>
                            <td><?= $h['entry_fee'] > 0 ? '₹'.number_format($h['entry_fee'],0) : '<span style="color:#1f8b4c;font-size:11px;">Free</span>' ?></td>
                            <td><span class="status-<?= $h['status'] ?>"><?= ucfirst($h['status']) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>



