<?php
session_start();
require 'security.php';
require 'db.php';
require 'audit.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header("Location: hackathons.php"); exit; }

// Hackathon details
$stmt = $pdo->prepare("SELECT h.*, u.name as organizer_name FROM hackathons h JOIN users u ON h.organizer_id = u.id WHERE h.id = ?");
$stmt->execute([$id]);
$h = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$h) { header("Location: hackathons.php"); exit; }

// Teams for this hackathon
$teamStmt = $pdo->prepare("
    SELECT t.*, u.name as leader_name,
    (SELECT COUNT(*) FROM team_members WHERE team_id = t.id AND status = 'accepted') as member_count
    FROM teams t JOIN users u ON t.created_by = u.id
    WHERE t.hackathon_id = ? AND t.status = 'open'
");
$teamStmt->execute([$id]);
$teams = $teamStmt->fetchAll(PDO::FETCH_ASSOC);

// Already registered?
$regStmt = $pdo->prepare("SELECT id FROM hackathon_registrations WHERE hackathon_id = ? AND user_id = ?");
$regStmt->execute([$id, $_SESSION['user_id']]);
$alreadyRegistered = $regStmt->fetch();

// Register action
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    verify_csrf_or_die();

    if (!$alreadyRegistered && $h['status'] !== 'completed') {
        $pdo->prepare("INSERT INTO hackathon_registrations (hackathon_id, user_id) VALUES (?, ?)")
            ->execute([$id, $_SESSION['user_id']]);
        $msg = 'success';
        $alreadyRegistered = true;
        audit_log($pdo, 'hackathon_registered', ['hackathon_id' => $id]);
    } elseif ($h['status'] === 'completed') {
        $msg = 'closed';
        audit_log($pdo, 'hackathon_register_blocked_completed', ['hackathon_id' => $id]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($h['title']) ?> - HackMatch</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">HackMatch</a>
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link active" href="hackathons.php">Hackathons</a></li>
                <li class="nav-item"><a class="nav-link" href="find-teammates.php">Find Teammates</a></li>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4">
    <a href="hackathons.php" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left"></i> Back to Hackathons</a>

    <?php if ($msg === 'success'): ?>
        <div class="alert alert-success">You have successfully registered for this hackathon!</div>
    <?php elseif ($msg === 'closed'): ?>
        <div class="alert alert-warning">This hackathon has already ended.</div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Main Info -->
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-body p-4">
                    <div class="d-flex gap-2 mb-3">
                        <?php
                            $badgeClass = match($h['status']) {
                                'upcoming'  => 'bg-primary',
                                'active'    => 'bg-success',
                                'completed' => 'bg-secondary',
                                default     => 'bg-light text-dark'
                            };
                        ?>
                        <span class="badge <?= $badgeClass ?>"><?= ucfirst($h['status']) ?></span>
                        <?php if ($h['entry_fee'] > 0): ?>
                            <span class="badge bg-warning text-dark">Entry Fee: ₹<?= number_format($h['entry_fee'], 0) ?></span>
                        <?php else: ?>
                            <span class="badge bg-success">Free to Enter</span>
                        <?php endif; ?>
                    </div>

                    <h3 class="fw-bold mb-3"><?= htmlspecialchars($h['title']) ?></h3>
                    <p class="text-muted"><?= nl2br(htmlspecialchars($h['description'])) ?></p>

                    <hr>
                    <div class="row text-center">
                        <div class="col-4">
                            <div class="text-muted small">Start Date</div>
                            <div class="fw-bold"><?= date('d M Y', strtotime($h['start_date'])) ?></div>
                        </div>
                        <div class="col-4">
                            <div class="text-muted small">End Date</div>
                            <div class="fw-bold"><?= date('d M Y', strtotime($h['end_date'])) ?></div>
                        </div>
                        <div class="col-4">
                            <div class="text-muted small">Organized by</div>
                            <div class="fw-bold"><?= htmlspecialchars($h['organizer_name']) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Open Teams -->
            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-people"></i> Open Teams (<?= count($teams) ?>)
                </div>
                <div class="card-body">
                    <?php if (empty($teams)): ?>
                        <p class="text-muted text-center py-3">No open teams yet. Be the first to create one!</p>
                    <?php else: ?>
                        <?php foreach($teams as $t): ?>
                        <div class="d-flex justify-content-between align-items-center p-3 border rounded mb-2">
                            <div>
                                <strong><?= htmlspecialchars($t['team_name']) ?></strong>
                                <div class="small text-muted">
                                    Led by <?= htmlspecialchars($t['leader_name']) ?> &nbsp;·&nbsp;
                                    <?= $t['member_count'] ?>/<?= $t['max_members'] ?> members
                                </div>
                            </div>
                            <a href="team.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-outline-primary">View Team</a>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="col-md-4">
            <div class="card mb-3">
                <div class="card-body text-center p-4">
                    <?php if ($alreadyRegistered): ?>
                        <div class="text-success mb-2"><i class="bi bi-check-circle-fill fs-3"></i></div>
                        <h6 class="fw-bold">You're Registered!</h6>
                        <p class="text-muted small">You have already registered for this hackathon.</p>
                        <a href="find-teammates.php" class="btn btn-primary w-100">Find Teammates</a>
                    <?php elseif ($h['status'] === 'completed'): ?>
                        <p class="text-muted">This hackathon has ended.</p>
                    <?php else: ?>
                        <h6 class="fw-bold mb-1">Ready to participate?</h6>
                        <p class="text-muted small mb-3">Register now and start building your team.</p>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <button name="register" class="btn btn-primary w-100">Register Now</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-3">
                    <h6 class="fw-bold mb-3">Quick Actions</h6>
                    <div class="d-grid gap-2">
                        <a href="find-teammates.php" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-search"></i> Find Teammates
                        </a>
                        <a href="team.php?hackathon_id=<?= $h['id'] ?>" class="btn btn-outline-success btn-sm">
                            <i class="bi bi-plus"></i> Create a Team
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

