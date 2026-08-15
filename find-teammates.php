<?php
session_start();
require 'security.php';
require 'db.php';
require 'audit.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId      = $_SESSION['user_id'];
$skillFilter = isset($_GET['skill']) ? trim($_GET['skill']) : '';
$search      = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build query - find users with their skills, exclude self
$query = "
    SELECT DISTINCT u.id, u.name, u.bio, u.plan,
        GROUP_CONCAT(DISTINCT us.skill_name ORDER BY us.skill_name SEPARATOR ',') as skills
    FROM users u
    LEFT JOIN user_skills us ON u.id = us.user_id
    WHERE u.id != ? AND u.role = 'user'
";
$params = [$userId];

if ($skillFilter) {
    $query .= " AND u.id IN (SELECT user_id FROM user_skills WHERE skill_name = ?)";
    $params[] = $skillFilter;
}
if ($search) {
    $query .= " AND (u.name LIKE ? OR u.bio LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$query .= " GROUP BY u.id ORDER BY u.plan DESC, u.name ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// All available skills for filter dropdown
$allSkills = $pdo->query("SELECT DISTINCT skill_name FROM user_skills ORDER BY skill_name")->fetchAll(PDO::FETCH_COLUMN);

// Handle team invite
$inviteMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_invite'])) {
    verify_csrf_or_die();

    $toUserId = (int)$_POST['to_user_id'];
    $teamId   = (int)$_POST['team_id'];

    $ownerCheck = $pdo->prepare("SELECT id, max_members, status FROM teams WHERE id = ? AND created_by = ?");
    $ownerCheck->execute([$teamId, $userId]);
    $team = $ownerCheck->fetch(PDO::FETCH_ASSOC);

    if (!$team || $team['status'] !== 'open') {
        $inviteMsg = "invalid_team";
        audit_log($pdo, 'invite_send_invalid_team', ['team_id' => $teamId, 'to_user_id' => $toUserId]);
    } else {
        $acceptedCountStmt = $pdo->prepare("SELECT COUNT(*) FROM team_members WHERE team_id = ? AND status = 'accepted'");
        $acceptedCountStmt->execute([$teamId]);
        $acceptedCount = (int)$acceptedCountStmt->fetchColumn();

        if ($acceptedCount >= (int)$team['max_members']) {
            $inviteMsg = "team_full";
            audit_log($pdo, 'invite_send_team_full', ['team_id' => $teamId, 'to_user_id' => $toUserId]);
        } else {
            // Check already invited
            $check = $pdo->prepare("SELECT id FROM team_members WHERE team_id = ? AND user_id = ?");
            $check->execute([$teamId, $toUserId]);
            if ($check->fetch()) {
                $inviteMsg = "already_invited";
                audit_log($pdo, 'invite_send_already_exists', ['team_id' => $teamId, 'to_user_id' => $toUserId]);
            } else {
                $pdo->prepare("INSERT INTO team_members (team_id, user_id, role, status) VALUES (?, ?, 'member', 'pending')")
                    ->execute([$teamId, $toUserId]);
                $inviteMsg = "sent";
                audit_log($pdo, 'invite_sent', ['team_id' => $teamId, 'to_user_id' => $toUserId]);
            }
        }
    }
}

// Teams created by current user (to send invites from)
$myTeams = $pdo->prepare("SELECT id, team_name FROM teams WHERE created_by = ? AND status = 'open'");
$myTeams->execute([$userId]);
$myTeams = $myTeams->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Find Teammates - HackMatch</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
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
                <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="hackathons.php">Hackathons</a></li>
                <li class="nav-item"><a class="nav-link active" href="find-teammates.php">Find Teammates</a></li>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link" href="profile.php"><i class="bi bi-person-circle"></i> <?= htmlspecialchars($_SESSION['user_name']) ?></a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4">

    <div class="mb-4">
        <h4 class="fw-bold mb-1">Find Teammates</h4>
        <p class="text-muted mb-0">Search for participants by skill, name, or expertise to build your dream team.</p>
    </div>

    <?php if ($inviteMsg === 'sent'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle"></i> Invite sent successfully! They will see it on their dashboard.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif ($inviteMsg === 'already_invited'): ?>
        <div class="alert alert-warning alert-dismissible fade show">
            This user has already been invited to that team.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif ($inviteMsg === 'team_full'): ?>
        <div class="alert alert-warning alert-dismissible fade show">
            This team is already full.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif ($inviteMsg === 'invalid_team'): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            Invalid team selected. Please try again.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Search & Filter -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search by name or bio..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-4">
                    <select name="skill" class="form-select">
                        <option value="">Filter by Skill</option>
                        <?php foreach($allSkills as $sk): ?>
                            <option value="<?= htmlspecialchars($sk) ?>" <?= $skillFilter===$sk?'selected':'' ?>>
                                <?= htmlspecialchars($sk) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100">Search</button>
                    <a href="find-teammates.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <p class="text-muted mb-3 small"><?= count($users) ?> participant(s) found</p>

    <!-- User Cards -->
    <?php if (empty($users)): ?>
        <div class="text-center py-5">
            <i class="bi bi-people fs-1 text-muted"></i>
            <h5 class="mt-3 text-muted">No participants found</h5>
            <p class="text-muted">Try a different skill or search term.</p>
        </div>
    <?php else: ?>
    <div class="row g-4">
        <?php foreach($users as $u): ?>
        <?php $userSkills = $u['skills'] ? explode(',', $u['skills']) : []; ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 teammate-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="profile-pic-circle" style="width:48px;height:48px;font-size:1.2rem;">
                            <?= strtoupper(substr($u['name'], 0, 1)) ?>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0">
                                <?= htmlspecialchars($u['name']) ?>
                                <?php if ($u['plan'] === 'pro'): ?>
                                    <span class="pro-badge ms-1">PRO</span>
                                <?php endif; ?>
                            </h6>
                            <small class="text-muted">Participant</small>
                        </div>
                    </div>

                    <?php if ($u['bio']): ?>
                        <p class="text-muted small mb-3"><?= htmlspecialchars(substr($u['bio'], 0, 80)) ?>...</p>
                    <?php endif; ?>

                    <!-- Skills -->
                    <div class="mb-3">
                        <?php if (!empty($userSkills)): ?>
                            <?php foreach(array_slice($userSkills, 0, 4) as $sk): ?>
                                <span class="skill-tag"><?= htmlspecialchars($sk) ?></span>
                            <?php endforeach; ?>
                            <?php if (count($userSkills) > 4): ?>
                                <span class="skill-tag">+<?= count($userSkills)-4 ?> more</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted small">No skills listed</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Invite Action -->
                <?php if (!empty($myTeams)): ?>
                <div class="card-footer bg-white border-top py-3">
                    <form method="POST" class="d-flex gap-2">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                        <input type="hidden" name="to_user_id" value="<?= $u['id'] ?>">
                        <select name="team_id" class="form-select form-select-sm">
                            <?php foreach($myTeams as $t): ?>
                                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['team_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button name="send_invite" class="btn btn-sm btn-primary text-nowrap">
                            <i class="bi bi-send"></i> Invite
                        </button>
                    </form>
                </div>
                <?php else: ?>
                <div class="card-footer bg-white border-top py-3">
                    <a href="team.php" class="btn btn-sm btn-outline-secondary w-100">
                        Create a team first to invite
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

