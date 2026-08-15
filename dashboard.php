<?php
session_start();
require 'security.php';
require 'db.php';
require 'audit.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$userPlan = $user['plan'] ?? ($_SESSION['user_plan'] ?? 'free');

$skillStmt = $pdo->prepare("SELECT skill_name FROM user_skills WHERE user_id = ?");
$skillStmt->execute([$userId]);
$skills = $skillStmt->fetchAll(PDO::FETCH_COLUMN);

$hackStmt = $pdo->query("SELECT * FROM hackathons WHERE status = 'upcoming' ORDER BY start_date ASC LIMIT 3");
$hackathons = $hackStmt->fetchAll(PDO::FETCH_ASSOC);

$teamStmt = $pdo->prepare("
    SELECT t.*, h.title as hackathon_title
    FROM teams t
    JOIN team_members tm ON t.id = tm.team_id
    JOIN hackathons h ON t.hackathon_id = h.id
    WHERE tm.user_id = ? AND tm.status = 'accepted'
    LIMIT 3
");
$teamStmt->execute([$userId]);
$myTeams = $teamStmt->fetchAll(PDO::FETCH_ASSOC);

$inviteStmt = $pdo->prepare("
    SELECT tm.id, t.team_name, u.name as leader_name, h.title as hackathon_title
    FROM team_members tm
    JOIN teams t ON tm.team_id = t.id
    JOIN users u ON t.created_by = u.id
    JOIN hackathons h ON t.hackathon_id = h.id
    WHERE tm.user_id = ? AND tm.status = 'pending'
");
$inviteStmt->execute([$userId]);
$invites = $inviteStmt->fetchAll(PDO::FETCH_ASSOC);
$inviteActionMsg = $_SESSION['invite_action_msg'] ?? '';
unset($_SESSION['invite_action_msg']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['invite_action'])) {
    verify_csrf_or_die();

    $inviteId = (int)($_POST['invite_id'] ?? 0);
    $action = $_POST['invite_action'];
    $status = $action === 'accept' ? 'accepted' : 'rejected';

    if ($action === 'accept') {
        $teamIdStmt = $pdo->prepare("SELECT team_id FROM team_members WHERE id = ? AND user_id = ? AND status = 'pending'");
        $teamIdStmt->execute([$inviteId, $userId]);
        $teamId = (int)$teamIdStmt->fetchColumn();

        if ($teamId > 0) {
            $planStmt = $pdo->prepare("SELECT plan FROM users WHERE id = ?");
            $planStmt->execute([$userId]);
            $plan = $planStmt->fetchColumn() ?: ($userPlan ?? 'free');

            $acceptedTeamsStmt = $pdo->prepare("SELECT COUNT(*) FROM team_members WHERE user_id = ? AND status = 'accepted'");
            $acceptedTeamsStmt->execute([$userId]);
            $acceptedTeamCount = (int)$acceptedTeamsStmt->fetchColumn();

            $teamCapStmt = $pdo->prepare("
                SELECT t.max_members,
                       (SELECT COUNT(*) FROM team_members WHERE team_id = t.id AND status = 'accepted') AS accepted_count
                FROM teams t
                WHERE t.id = ? AND t.status = 'open'
            ");
            $teamCapStmt->execute([$teamId]);
            $teamCap = $teamCapStmt->fetch(PDO::FETCH_ASSOC);

            if ($plan === 'free' && $acceptedTeamCount >= 2) {
                $_SESSION['invite_action_msg'] = 'free_limit';
                audit_log($pdo, 'invite_accept_blocked_free_limit', ['invite_id' => $inviteId, 'team_id' => $teamId]);
            } elseif (!$teamCap || (int)$teamCap['accepted_count'] >= (int)$teamCap['max_members']) {
                $_SESSION['invite_action_msg'] = 'team_full';
                audit_log($pdo, 'invite_accept_blocked_team_full', ['invite_id' => $inviteId, 'team_id' => $teamId]);
            } else {
                $pdo->prepare("UPDATE team_members SET status = 'accepted' WHERE id = ? AND user_id = ?")
                    ->execute([$inviteId, $userId]);
                $_SESSION['invite_action_msg'] = 'accepted';
                audit_log($pdo, 'invite_accepted', ['invite_id' => $inviteId, 'team_id' => $teamId]);
            }
        } else {
            $_SESSION['invite_action_msg'] = 'not_found';
            audit_log($pdo, 'invite_accept_not_found', ['invite_id' => $inviteId]);
        }
    } else {
        $pdo->prepare("UPDATE team_members SET status = ? WHERE id = ? AND user_id = ?")
            ->execute([$status, $inviteId, $userId]);
        $_SESSION['invite_action_msg'] = 'rejected';
        audit_log($pdo, 'invite_rejected', ['invite_id' => $inviteId]);
    }

    header("Location: dashboard.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - HackMatch</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">HackMatch</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link active" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="hackathons.php">Hackathons</a></li>
                <li class="nav-item"><a class="nav-link" href="find-teammates.php">Find Teammates</a></li>
                <?php if (($_SESSION['user_role'] ?? '') === 'organizer'): ?>
                <li class="nav-item"><a class="nav-link" href="post-hackathon.php">Post Hackathon</a></li>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav">
                <?php if ($userPlan === 'free'): ?>
                <li class="nav-item"><a class="nav-link" href="pricing.php">Upgrade</a></li>
                <?php else: ?>
                <li class="nav-item"><span class="nav-link">Pro Member</span></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="profile.php"><?= htmlspecialchars($user['name']) ?></a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4">
    <?php if ($inviteActionMsg === 'accepted'): ?>
        <div class="alert alert-success">Invite accepted successfully.</div>
    <?php elseif ($inviteActionMsg === 'rejected'): ?>
        <div class="alert alert-info">Invite rejected.</div>
    <?php elseif ($inviteActionMsg === 'free_limit'): ?>
        <div class="alert alert-warning">Free plan users can join up to 2 teams. Upgrade to join more.</div>
    <?php elseif ($inviteActionMsg === 'team_full'): ?>
        <div class="alert alert-warning">This team is already full or no longer open.</div>
    <?php elseif ($inviteActionMsg === 'not_found'): ?>
        <div class="alert alert-danger">Invite not found or already processed.</div>
    <?php endif; ?>

    <div class="section-box">
        <h5 class="mb-2">Hello, <?= htmlspecialchars($user['name']) ?></h5>
        <p class="mb-0 small">
            <?php if (!empty($skills)): ?>
                Skills:
                <?php foreach ($skills as $s): ?>
                    <span class="badge bg-light text-dark border me-1"><?= htmlspecialchars($s) ?></span>
                <?php endforeach; ?>
            <?php else: ?>
                <a href="profile.php">Add your skills</a>
            <?php endif; ?>
        </p>
    </div>

    <?php if (!empty($invites)): ?>
    <div class="section-box">
        <h6 class="fw-bold mb-3">Team Invites (<?= count($invites) ?>)</h6>
        <?php foreach ($invites as $inv): ?>
        <div class="item-row d-flex justify-content-between align-items-center">
            <div>
                <strong><?= htmlspecialchars($inv['team_name']) ?></strong>
                <span class="text-muted">- <?= htmlspecialchars($inv['hackathon_title']) ?></span><br>
                <small class="text-muted">Leader: <?= htmlspecialchars($inv['leader_name']) ?></small>
            </div>
            <form method="POST" class="d-flex gap-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="invite_id" value="<?= $inv['id'] ?>">
                <button name="invite_action" value="accept" class="btn btn-sm btn-success">Accept</button>
                <button name="invite_action" value="reject" class="btn btn-sm btn-outline-danger">Reject</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-md-7">
            <div class="section-box h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-bold">Upcoming Hackathons</span>
                    <a href="hackathons.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>

                <?php if (empty($hackathons)): ?>
                    <p class="text-muted text-center py-2">No hackathons available right now</p>
                <?php else: ?>
                    <?php foreach ($hackathons as $h): ?>
                    <div class="item-row d-flex justify-content-between align-items-center">
                        <div>
                            <strong><?= htmlspecialchars($h['title']) ?></strong><br>
                            <small class="text-muted"><?= date('d M Y', strtotime($h['start_date'])) ?></small>
                            <?php if ($h['entry_fee'] > 0): ?>
                            <span class="badge bg-light text-dark border ms-2">INR <?= $h['entry_fee'] ?></span>
                            <?php else: ?>
                            <span class="badge bg-light text-dark border ms-2">Free</span>
                            <?php endif; ?>
                        </div>
                        <a href="hackathon-detail.php?id=<?= $h['id'] ?>" class="btn btn-sm btn-primary">View</a>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-md-5">
            <div class="section-box h-100">
                <h6 class="fw-bold mb-3">My Teams</h6>
                <?php if (empty($myTeams)): ?>
                    <p class="text-muted text-center py-2">No teams yet</p>
                    <a href="find-teammates.php" class="btn btn-outline-primary w-100">Find Teammates</a>
                <?php else: ?>
                    <?php foreach ($myTeams as $t): ?>
                    <div class="item-row">
                        <strong><?= htmlspecialchars($t['team_name']) ?></strong><br>
                        <small class="text-muted"><?= htmlspecialchars($t['hackathon_title']) ?></small>
                    </div>
                    <?php endforeach; ?>
                    <a href="find-teammates.php" class="btn btn-outline-primary w-100 mt-2">Find More Teammates</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($userPlan === 'free'): ?>
    <div class="section-box mt-4 text-center">
        <h6 class="mb-2">Get Pro plan and join unlimited teams.</h6>
        <a href="pricing.php" class="btn btn-warning btn-sm">Upgrade</a>
    </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
