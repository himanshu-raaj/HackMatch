<?php
session_start();
require 'security.php';
require 'db.php';
require 'audit.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId  = $_SESSION['user_id'];
$success = '';
$error   = '';

$userPlanStmt = $pdo->prepare("SELECT plan FROM users WHERE id = ?");
$userPlanStmt->execute([$userId]);
$userPlan = $userPlanStmt->fetchColumn() ?: ($_SESSION['user_plan'] ?? 'free');

// Hackathons list for dropdown
$hackathons = $pdo->query("SELECT id, title FROM hackathons WHERE status != 'completed' ORDER BY start_date ASC")->fetchAll(PDO::FETCH_ASSOC);

// Create team
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_team'])) {
    verify_csrf_or_die();

    $teamName    = trim($_POST['team_name']);
    $hackId      = (int)$_POST['hackathon_id'];
    $maxMembers  = (int)$_POST['max_members'];

    $acceptedTeamsStmt = $pdo->prepare("SELECT COUNT(*) FROM team_members WHERE user_id = ? AND status = 'accepted'");
    $acceptedTeamsStmt->execute([$userId]);
    $acceptedTeamCount = (int)$acceptedTeamsStmt->fetchColumn();

    if (empty($teamName) || !$hackId) {
        $error = "Please fill in all required fields.";
        audit_log($pdo, 'team_create_failed_validation', ['hackathon_id' => $hackId]);
    } elseif ($maxMembers < 2 || $maxMembers > 6) {
        $error = "Team size must be between 2 and 6.";
        audit_log($pdo, 'team_create_failed_size', ['max_members' => $maxMembers]);
    } elseif ($userPlan === 'free' && $acceptedTeamCount >= 2) {
        $error = "Free plan users can join/create up to 2 teams. Upgrade to create more.";
        audit_log($pdo, 'team_create_blocked_free_limit', ['accepted_team_count' => $acceptedTeamCount]);
    } else {
        $pdo->prepare("INSERT INTO teams (hackathon_id, created_by, team_name, max_members, status) VALUES (?, ?, ?, ?, 'open')")
            ->execute([$hackId, $userId, $teamName, $maxMembers]);
        $newTeamId = $pdo->lastInsertId();

        // Add creator as leader
        $pdo->prepare("INSERT INTO team_members (team_id, user_id, role, status) VALUES (?, ?, 'leader', 'accepted')")
            ->execute([$newTeamId, $userId]);

        $success = "Team '{$teamName}' created successfully!";
        audit_log($pdo, 'team_created', ['team_id' => (int)$newTeamId, 'hackathon_id' => $hackId, 'max_members' => $maxMembers]);
    }
}

// Remove member
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_member'])) {
    verify_csrf_or_die();

    $memberId = (int)$_POST['member_id'];
    $teamId   = (int)$_POST['team_id'];
    // Only leader can remove
    $check = $pdo->prepare("SELECT id FROM teams WHERE id = ? AND created_by = ?");
    $check->execute([$teamId, $userId]);
    if ($check->fetch()) {
        $pdo->prepare("DELETE FROM team_members WHERE id = ? AND role != 'leader'")->execute([$memberId]);
        $success = "Member removed from team.";
        audit_log($pdo, 'team_member_removed', ['team_id' => $teamId, 'member_row_id' => $memberId]);
    } else {
        audit_log($pdo, 'team_member_remove_blocked_not_leader', ['team_id' => $teamId, 'member_row_id' => $memberId]);
    }
}

// My teams (as leader or member)
$myTeams = $pdo->prepare("
    SELECT t.*, h.title as hackathon_title, tm.role as my_role
    FROM teams t
    JOIN team_members tm ON t.id = tm.team_id
    JOIN hackathons h ON t.hackathon_id = h.id
    WHERE tm.user_id = ? AND tm.status = 'accepted'
    ORDER BY t.id DESC
");
$myTeams->execute([$userId]);
$myTeams = $myTeams->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Teams — HackMatch</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="style.css">
    <style>
        body { background: #f4f6fb; font-family: 'DM Sans', sans-serif; }
        .navbar-brand { font-family: 'Syne', sans-serif; font-weight: 800; }
        .card { border-radius: 16px; border: 1px solid #e8ecf4; }
        .card-header { border-radius: 16px 16px 0 0 !important; background: #fff; border-bottom: 1px solid #e8ecf4; font-family: 'Syne', sans-serif; font-weight: 700; font-size: 15px; padding: 18px 24px; }
        .form-control, .form-select { border-radius: 10px; border: 1px solid #dde3f0; padding: 11px 14px; font-size: 14px; }
        .form-control:focus, .form-select:focus { border-color: #4f7cff; box-shadow: 0 0 0 3px rgba(79,124,255,0.1); }
        .btn-create { background: linear-gradient(135deg, #4f7cff, #6366f1); border: none; border-radius: 10px; color: #fff; font-family: 'Syne', sans-serif; font-weight: 700; padding: 11px 28px; font-size: 14px; box-shadow: 0 4px 16px rgba(79,124,255,0.3); transition: all 0.2s; }
        .btn-create:hover { opacity: 0.9; transform: translateY(-1px); color: #fff; }
        .team-card { background: #fff; border: 1px solid #e8ecf4; border-radius: 14px; padding: 24px; margin-bottom: 16px; transition: box-shadow 0.2s; }
        .team-card:hover { box-shadow: 0 4px 20px rgba(79,124,255,0.08); }
        .member-avatar { width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, #4f7cff, #7c3aed); display: flex; align-items: center; justify-content: center; color: #fff; font-size: 13px; font-weight: 700; flex-shrink: 0; }
        .leader-badge { background: #fef3c7; color: #d97706; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 20px; }
        .status-open   { background: #d1fae5; color: #059669; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 20px; }
        .status-full   { background: #fee2e2; color: #dc2626; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 20px; }
        .status-closed { background: #f3f4f6; color: #6b7280; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 20px; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand" href="dashboard.php">HackMatch</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="hackathons.php">Hackathons</a></li>
                <li class="nav-item"><a class="nav-link" href="find-teammates.php">Find Teammates</a></li>
                <li class="nav-item"><a class="nav-link active" href="team.php">My Teams</a></li>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link" href="profile.php"><i class="bi bi-person-circle"></i> Profile</a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4" style="max-width:960px;">

    <?php if ($success): ?>
        <div class="alert alert-success d-flex align-items-center gap-2 mb-4">
            <i class="bi bi-check-circle-fill"></i> <?= $success ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger mb-4"><?= $error ?></div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Create Team Form -->
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-header"><i class="bi bi-plus-circle me-2"></i>Create New Team</div>
                <div class="card-body p-4">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                        <div class="mb-3">
                            <label class="form-label fw-medium small">Team Name <span class="text-danger">*</span></label>
                            <input type="text" name="team_name" class="form-control" placeholder="e.g. Code Breakers" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-medium small">Hackathon <span class="text-danger">*</span></label>
                            <select name="hackathon_id" class="form-select" required>
                                <option value="">Select Hackathon</option>
                                <?php foreach($hackathons as $h): ?>
                                    <option value="<?= $h['id'] ?>"><?= htmlspecialchars($h['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-medium small">Max Team Size</label>
                            <select name="max_members" class="form-select">
                                <option value="2">2 Members</option>
                                <option value="3">3 Members</option>
                                <option value="4" selected>4 Members</option>
                                <option value="5">5 Members</option>
                                <option value="6">6 Members</option>
                            </select>
                        </div>
                        <button type="submit" name="create_team" class="btn-create w-100">
                            <i class="bi bi-plus-lg me-1"></i> Create Team
                        </button>
                    </form>
                </div>
            </div>

            <!-- Tips -->
            <div class="card shadow-sm mt-3">
                <div class="card-body p-3">
                    <div class="fw-bold small mb-2" style="font-family:'Syne',sans-serif;"><i class="bi bi-lightbulb me-1 text-warning"></i> Tips</div>
                    <ul class="small text-muted mb-0 ps-3">
                        <li class="mb-1">Create a team then invite members from <a href="find-teammates.php">Find Teammates</a></li>
                        <li class="mb-1">Set team status to "Closed" when your team is complete</li>
                        <li>Only team leaders can remove members</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- My Teams -->
        <div class="col-md-8">
            <h5 class="fw-bold mb-3" style="font-family:'Syne',sans-serif;">
                My Teams <span class="text-muted fw-normal fs-6">(<?= count($myTeams) ?>)</span>
            </h5>

            <?php if (empty($myTeams)): ?>
                <div class="card shadow-sm text-center py-5">
                    <div class="card-body">
                        <i class="bi bi-people fs-1 text-muted mb-3 d-block"></i>
                        <h6 class="text-muted">No teams yet</h6>
                        <p class="text-muted small">Create a team or wait for an invite from another participant.</p>
                        <a href="find-teammates.php" class="btn btn-outline-primary btn-sm mt-2">Find Teammates</a>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach($myTeams as $team): ?>
                <?php
                    // Get members for this team
                    $members = $pdo->prepare("
                        SELECT tm.id as tm_id, u.name, u.id as uid, tm.role, tm.status,
                        GROUP_CONCAT(us.skill_name SEPARATOR ',') as skills
                        FROM team_members tm
                        JOIN users u ON tm.user_id = u.id
                        LEFT JOIN user_skills us ON u.id = us.user_id
                        WHERE tm.team_id = ? AND tm.status = 'accepted'
                        GROUP BY tm.id, u.name, u.id, tm.role, tm.status
                    ");
                    $members->execute([$team['id']]);
                    $memberList = $members->fetchAll(PDO::FETCH_ASSOC);
                    $memberCount = count($memberList);
                ?>
                <div class="team-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h6 class="fw-bold mb-1" style="font-family:'Syne',sans-serif;">
                                <?= htmlspecialchars($team['team_name']) ?>
                                <?php if ($team['my_role'] === 'leader'): ?>
                                    <span class="leader-badge ms-1">Leader</span>
                                <?php endif; ?>
                            </h6>
                            <div class="small text-muted">
                                <i class="bi bi-trophy me-1"></i><?= htmlspecialchars($team['hackathon_title']) ?>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="small text-muted"><?= $memberCount ?>/<?= $team['max_members'] ?></span>
                            <span class="status-<?= $team['status'] ?>"><?= ucfirst($team['status']) ?></span>
                        </div>
                    </div>

                    <!-- Members -->
                    <div class="mb-3">
                        <div class="small fw-medium text-muted mb-2">MEMBERS</div>
                        <?php foreach($memberList as $m): ?>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <div class="member-avatar"><?= strtoupper(substr($m['name'], 0, 1)) ?></div>
                                <div>
                                    <div class="small fw-medium"><?= htmlspecialchars($m['name']) ?></div>
                                    <?php if ($m['skills']): ?>
                                    <div>
                                        <?php foreach(array_slice(explode(',', $m['skills']), 0, 2) as $sk): ?>
                                            <span class="badge bg-light text-primary border" style="font-size:10px;"><?= htmlspecialchars($sk) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($m['role'] === 'leader'): ?>
                                    <span class="leader-badge">Leader</span>
                                <?php elseif ($team['my_role'] === 'leader' && $m['uid'] !== $userId): ?>
                                        <form method="POST" onsubmit="return confirm('Remove this member?')">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                            <input type="hidden" name="team_id" value="<?= $team['id'] ?>">
                                            <input type="hidden" name="member_id" value="<?= $m['tm_id'] ?>">
                                        <button name="remove_member" class="btn btn-sm btn-outline-danger" style="font-size:11px;padding:2px 8px;">
                                            <i class="bi bi-x"></i> Remove
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <?php if ($memberCount < $team['max_members']): ?>
                        <div class="mt-2">
                            <a href="find-teammates.php" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-person-plus"></i> Invite More Teammates
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

