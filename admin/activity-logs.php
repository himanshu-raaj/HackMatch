<?php
session_start();
require '../security.php';
require '../db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        action_name VARCHAR(120) NOT NULL,
        meta_json TEXT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_activity_logs_user_id (user_id),
        INDEX idx_activity_logs_action_name (action_name),
        INDEX idx_activity_logs_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$search = trim($_GET['search'] ?? '');
$action = trim($_GET['action'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$export = trim($_GET['export'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(u.name LIKE ? OR l.action_name LIKE ? OR l.meta_json LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($action !== '') {
    $where[] = "l.action_name = ?";
    $params[] = $action;
}

if ($dateFrom !== '') {
    $where[] = "DATE(l.created_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $where[] = "DATE(l.created_at) <= ?";
    $params[] = $dateTo;
}

$whereSql = '';
if (!empty($where)) {
    $whereSql = 'WHERE ' . implode(' AND ', $where);
}

if ($export === 'csv') {
    $exportSql = "
        SELECT l.id, u.name AS user_name, u.email AS user_email, l.action_name, l.meta_json, l.ip_address, l.created_at
        FROM activity_logs l
        LEFT JOIN users u ON l.user_id = u.id
        $whereSql
        ORDER BY l.id DESC
        LIMIT 5000
    ";
    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($params);
    $rows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="activity-logs-' . date('Ymd-His') . '.csv"');
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    fputcsv($out, ['id', 'user_name', 'user_email', 'action_name', 'meta_json', 'ip_address', 'created_at']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['id'],
            $row['user_name'],
            $row['user_email'],
            $row['action_name'],
            $row['meta_json'],
            $row['ip_address'],
            $row['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$countSql = "
    SELECT COUNT(*)
    FROM activity_logs l
    LEFT JOIN users u ON l.user_id = u.id
    $whereSql
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$dataSql = "
    SELECT l.*, u.name AS user_name, u.email AS user_email
    FROM activity_logs l
    LEFT JOIN users u ON l.user_id = u.id
    $whereSql
    ORDER BY l.id DESC
    LIMIT $perPage OFFSET $offset
";
$dataStmt = $pdo->prepare($dataSql);
$dataStmt->execute($params);
$logs = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

$actions = $pdo->query("SELECT DISTINCT action_name FROM activity_logs ORDER BY action_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$topActions = $pdo->query("
    SELECT action_name, COUNT(*) AS total
    FROM activity_logs
    GROUP BY action_name
    ORDER BY total DESC, action_name ASC
    LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

function build_page_link(int $targetPage): string
{
    $query = $_GET;
    $query['page'] = $targetPage;
    unset($query['export']);
    return 'activity-logs.php?' . http_build_query($query);
}

function build_action_link(string $action): string
{
    $query = $_GET;
    $query['action'] = $action;
    $query['page'] = 1;
    unset($query['export']);
    return 'activity-logs.php?' . http_build_query($query);
}

function build_csv_export_link(): string
{
    $query = $_GET;
    $query['export'] = 'csv';
    unset($query['page']);
    return 'activity-logs.php?' . http_build_query($query);
}

function action_severity(string $actionName): array
{
    $name = strtolower($actionName);

    if (str_contains($name, 'blocked') || str_contains($name, 'failed') || str_contains($name, 'invalid')) {
        return ['warn', 'Warning'];
    }
    if (str_contains($name, 'deleted') || str_contains($name, 'remove') || str_contains($name, 'rejected')) {
        return ['danger', 'Critical'];
    }
    if (str_contains($name, 'admin') || str_contains($name, 'role') || str_contains($name, 'plan')) {
        return ['security', 'Security'];
    }
    return ['info', 'Info'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Activity Logs - HackMatch Admin</title>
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
        .topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; }
        .topbar h4 { font-family:'Syne',sans-serif; font-size:22px; font-weight:800; margin:0; }
        .section-card { background:#0f1420; border:1px solid rgba(255,255,255,0.07); border-radius:14px; overflow:hidden; }
        .section-header { padding:18px 24px; border-bottom:1px solid rgba(255,255,255,0.07); display:flex; justify-content:space-between; align-items:center; }
        .section-header h6 { font-family:'Syne',sans-serif; font-size:15px; font-weight:700; margin:0; }
        .chips-wrap { padding:14px 24px; border-bottom:1px solid rgba(255,255,255,0.07); display:flex; flex-wrap:wrap; gap:8px; }
        .chip { color:#93c5fd; background:rgba(59,130,246,0.15); border:1px solid rgba(59,130,246,0.25); border-radius:999px; padding:5px 10px; font-size:12px; text-decoration:none; }
        .chip:hover { color:#dbeafe; background:rgba(59,130,246,0.24); }
        .chip.active { color:#fff; background:rgba(59,130,246,0.42); border-color:rgba(96,165,250,0.62); }
        .filter-bar { padding:16px 24px; border-bottom:1px solid rgba(255,255,255,0.07); display:grid; gap:10px; grid-template-columns:2fr 1.2fr 1fr 1fr auto auto auto; }
        .filter-bar input, .filter-bar select { background:#161c2d; border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:8px 14px; font-size:13px; color:#f0f2f8; outline:none; }
        .filter-bar button { background:linear-gradient(135deg,#4f7cff,#6366f1); border:none; border-radius:8px; color:#fff; padding:8px 16px; font-size:13px; font-weight:600; cursor:pointer; }
        .btn-export { background:rgba(16,185,129,0.18); color:#6ee7b7; border:1px solid rgba(16,185,129,0.35); border-radius:8px; padding:8px 12px; text-decoration:none; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:6px; }
        .btn-export:hover { color:#d1fae5; border-color:rgba(16,185,129,0.58); }
        .btn-linkish { color:#6b7590; text-decoration:none; font-size:13px; padding:8px 4px; }
        .btn-linkish:hover { color:#f0f2f8; }
        table { width:100%; border-collapse:collapse; }
        th { padding:12px 20px; font-size:11px; text-transform:uppercase; letter-spacing:0.8px; color:#6b7590; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.05); text-align:left; }
        td { padding:14px 20px; font-size:13px; border-bottom:1px solid rgba(255,255,255,0.04); vertical-align:top; }
        tr:last-child td { border-bottom:none; }
        tr:hover td { background:rgba(255,255,255,0.02); }
        .action-badge { background:rgba(79,124,255,0.15); color:#a7c3ff; font-size:11px; border-radius:20px; padding:3px 10px; display:inline-block; }
        .severity { font-size:10px; border-radius:999px; padding:3px 8px; margin-left:8px; font-weight:600; letter-spacing:0.2px; }
        .severity-info { background:rgba(59,130,246,0.2); color:#bfdbfe; }
        .severity-warn { background:rgba(245,158,11,0.2); color:#fde68a; }
        .severity-danger { background:rgba(239,68,68,0.2); color:#fecaca; }
        .severity-security { background:rgba(168,85,247,0.22); color:#ddd6fe; }
        .meta-box { margin-top:6px; font-size:11px; color:#94a3b8; white-space:pre-wrap; word-break:break-word; max-width:520px; }
        .meta-actions { margin-top:6px; }
        .btn-meta { background:rgba(148,163,184,0.16); border:1px solid rgba(148,163,184,0.28); color:#cbd5e1; border-radius:6px; font-size:11px; padding:4px 8px; }
        .btn-meta:hover { color:#fff; border-color:rgba(148,163,184,0.44); }
        .pagination-wrap { padding:16px 20px; border-top:1px solid rgba(255,255,255,0.07); display:flex; justify-content:space-between; align-items:center; }
        .pager a { color:#cbd5e1; text-decoration:none; margin-right:10px; font-size:13px; }
        .pager a.disabled { color:#475569; pointer-events:none; }
        .refresh-wrap { display:flex; align-items:center; gap:10px; }
        .refresh-wrap input[type="checkbox"] { transform: translateY(1px); }
        .refresh-hint { color:#94a3b8; font-size:12px; }
        .modal-content { background:#0f1420; border:1px solid rgba(255,255,255,0.12); color:#f0f2f8; }
        .modal-header, .modal-footer { border-color:rgba(255,255,255,0.12); }
        .meta-pre { background:#111827; border:1px solid rgba(148,163,184,0.25); border-radius:10px; padding:12px; color:#dbeafe; font-size:12px; white-space:pre-wrap; word-break:break-word; max-height:420px; overflow:auto; }
        @media (max-width:1200px) {
            .filter-bar { grid-template-columns:1fr 1fr; }
        }
    </style>`r`n
</head>
<body>

<div class="sidebar">
    <div class="sidebar-brand">
        <div class="sidebar-icon">HM</div> HackMatch
    </div>
    <div class="nav-section">Overview</div>
    <a class="nav-item" href="dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a>
    <a class="nav-item" href="../hackathons.php"><i class="bi bi-trophy"></i> Hackathons</a>
    <div class="nav-section">Management</div>
    <a class="nav-item" href="users.php"><i class="bi bi-people"></i> Users</a>
    <a class="nav-item active" href="activity-logs.php"><i class="bi bi-journal-text"></i> Activity Logs</a>
    <a class="nav-item" href="../hackathons.php"><i class="bi bi-calendar-event"></i> Events</a>
    <div class="nav-section">Platform</div>
    <a class="nav-item" href="../pricing.php"><i class="bi bi-credit-card"></i> Pricing</a>
    <a class="nav-item" href="../index.php" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View Site</a>
    <a class="nav-item" href="../logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
</div>

<div class="main">
    <div class="topbar">
        <div>
            <h4>Activity Logs</h4>
            <p style="color:#6b7590;font-size:13px;margin-top:4px;"><?= $totalRows ?> records found</p>
        </div>
        <div class="refresh-wrap">
            <label class="refresh-hint"><input type="checkbox" id="autoRefreshToggle"> Auto-refresh (15s)</label>
        </div>
    </div>

    <div class="section-card">
        <div class="section-header">
            <h6><i class="bi bi-journal-text me-2"></i>Audit Trail</h6>
        </div>

        <?php if (!empty($topActions)): ?>
        <div class="chips-wrap">
            <?php foreach ($topActions as $item): ?>
                <?php $isActive = ($action === $item['action_name']); ?>
                <a class="chip <?= $isActive ? 'active' : '' ?>" href="<?= htmlspecialchars(build_action_link($item['action_name'])) ?>">
                    <?= htmlspecialchars($item['action_name']) ?> (<?= (int)$item['total'] ?>)
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" placeholder="Search by user, action, or metadata..." value="<?= htmlspecialchars($search) ?>">
            <select name="action">
                <option value="">All Actions</option>
                <?php foreach ($actions as $a): ?>
                    <option value="<?= htmlspecialchars($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= htmlspecialchars($a) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
            <button type="submit">Filter</button>
            <a href="<?= htmlspecialchars(build_csv_export_link()) ?>" class="btn-export"><i class="bi bi-download"></i> Export CSV</a>
            <a href="activity-logs.php" class="btn-linkish">Reset</a>
        </form>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Meta</th>
                    <th>IP</th>
                    <th>Time</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;color:#94a3b8;padding:28px;">No logs found for selected filters.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <?php [$severityKey, $severityLabel] = action_severity((string)$log['action_name']); ?>
                        <tr>
                            <td>#<?= (int)$log['id'] ?></td>
                            <td>
                                <?php if (!empty($log['user_name'])): ?>
                                    <div style="font-weight:600;"><?= htmlspecialchars($log['user_name']) ?></div>
                                    <div style="font-size:11px;color:#6b7590;"><?= htmlspecialchars((string)$log['user_email']) ?></div>
                                <?php else: ?>
                                    <span style="color:#94a3b8;">System/Unknown</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="action-badge"><?= htmlspecialchars($log['action_name']) ?></span>
                                <span class="severity severity-<?= htmlspecialchars($severityKey) ?>"><?= htmlspecialchars($severityLabel) ?></span>
                            </td>
                            <td>
                                <?php if (!empty($log['meta_json'])): ?>
                                    <div class="meta-box"><?= htmlspecialchars($log['meta_json']) ?></div>
                                    <div class="meta-actions">
                                        <button
                                            type="button"
                                            class="btn-meta"
                                            data-bs-toggle="modal"
                                            data-bs-target="#metaModal"
                                            data-log-id="<?= (int)$log['id'] ?>"
                                            data-action="<?= htmlspecialchars((string)$log['action_name'], ENT_QUOTES) ?>"
                                            data-meta="<?= htmlspecialchars((string)$log['meta_json'], ENT_QUOTES) ?>"
                                        >
                                            View JSON
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span style="color:#64748b;">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars((string)$log['ip_address']) ?></td>
                            <td><?= htmlspecialchars((string)$log['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="pagination-wrap">
            <div style="font-size:12px;color:#94a3b8;">
                Page <?= $page ?> of <?= $totalPages ?>
            </div>
            <div class="pager">
                <a class="<?= $page <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars(build_page_link(1)) ?>">First</a>
                <a class="<?= $page <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars(build_page_link(max(1, $page - 1))) ?>">Prev</a>
                <a class="<?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= htmlspecialchars(build_page_link(min($totalPages, $page + 1))) ?>">Next</a>
                <a class="<?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= htmlspecialchars(build_page_link($totalPages)) ?>">Last</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="metaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Log Meta Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 small text-secondary" id="metaModalLabel"></div>
                <pre class="meta-pre" id="metaModalContent">No data</pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-light btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    var storageKey = 'hackmatch_logs_auto_refresh';
    var checkbox = document.getElementById('autoRefreshToggle');
    var timerId = null;

    if (checkbox) {
        var saved = localStorage.getItem(storageKey);
        checkbox.checked = saved === '1';

        var applyAutoRefresh = function () {
            if (timerId) {
                clearInterval(timerId);
                timerId = null;
            }
            if (checkbox.checked) {
                timerId = setInterval(function () {
                    window.location.reload();
                }, 15000);
            }
        };

        checkbox.addEventListener('change', function () {
            localStorage.setItem(storageKey, checkbox.checked ? '1' : '0');
            applyAutoRefresh();
        });

        applyAutoRefresh();
    }

    var metaModal = document.getElementById('metaModal');
    if (metaModal) {
        metaModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var logId = button.getAttribute('data-log-id') || '';
            var action = button.getAttribute('data-action') || '';
            var rawMeta = button.getAttribute('data-meta') || '';
            var label = document.getElementById('metaModalLabel');
            var content = document.getElementById('metaModalContent');

            label.textContent = 'Log #' + logId + ' | ' + action;

            try {
                var parsed = JSON.parse(rawMeta);
                content.textContent = JSON.stringify(parsed, null, 2);
            } catch (e) {
                content.textContent = rawMeta || 'No metadata';
            }
        });
    }
})();
</script>
</body>
</html>



