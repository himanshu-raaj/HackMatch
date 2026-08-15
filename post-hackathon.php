<?php
session_start();
require 'security.php';
require 'db.php';
require 'audit.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
if (!in_array($_SESSION['user_role'], ['organizer', 'admin'])) {
    header("Location: dashboard.php");
    exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $title       = trim($_POST['title']);
    $description = trim($_POST['description']);
    $start_date  = $_POST['start_date'];
    $end_date    = $_POST['end_date'];
    $entry_fee   = (float)$_POST['entry_fee'];

    if (empty($title) || empty($description) || empty($start_date) || empty($end_date)) {
        $error = "All fields are required.";
    } elseif ($end_date < $start_date) {
        $error = "End date cannot be before start date.";
    } elseif ($entry_fee > 0 && $_SESSION['user_plan'] === 'free') {
        $error = "Upgrade to Pro to post paid hackathons.";
        audit_log($pdo, 'hackathon_post_blocked_free_paid', ['entry_fee' => $entry_fee]);
    } else {
        $pdo->prepare("INSERT INTO hackathons (organizer_id, title, description, start_date, end_date, entry_fee, status) VALUES (?, ?, ?, ?, ?, ?, 'upcoming')")
            ->execute([$_SESSION['user_id'], $title, $description, $start_date, $end_date, $entry_fee]);
        audit_log($pdo, 'hackathon_posted', ['title' => $title, 'entry_fee' => $entry_fee, 'start_date' => $start_date]);
        $success = "Hackathon posted successfully!";
    }
}

// My posted hackathons
$myHack = $pdo->prepare("SELECT * FROM hackathons WHERE organizer_id = ? ORDER BY created_at DESC");
$myHack->execute([$_SESSION['user_id']]);
$myHackathons = $myHack->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Post Hackathon - HackMatch</title>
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
                <li class="nav-item"><a class="nav-link" href="hackathons.php">Hackathons</a></li>
                <li class="nav-item"><a class="nav-link active" href="post-hackathon.php">Post Hackathon</a></li>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4">
    <div class="row g-4">

        <!-- Post Form -->
        <div class="col-md-7">
            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-plus-circle"></i> Post a New Hackathon
                </div>
                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= $error ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success"><?= $success ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                        <div class="mb-3">
                            <label class="form-label fw-medium">Hackathon Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" placeholder="e.g. Smart India Hackathon 2026" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-medium">Description <span class="text-danger">*</span></label>
                            <textarea name="description" class="form-control" rows="4" placeholder="Describe the hackathon theme, problem statements, prizes, etc." required></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-medium">Start Date <span class="text-danger">*</span></label>
                                <input type="date" name="start_date" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-medium">End Date <span class="text-danger">*</span></label>
                                <input type="date" name="end_date" class="form-control" required>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-medium">Entry Fee (₹)</label>
                            <input type="number" name="entry_fee" class="form-control" value="0" min="0" step="0.01">
                            <small class="text-muted">Set to 0 for a free hackathon. Paid hackathons require a Pro account.</small>
                        </div>
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-send"></i> Publish Hackathon
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- My Hackathons -->
        <div class="col-md-5">
            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-list-ul"></i> My Posted Hackathons
                </div>
                <div class="card-body p-3">
                    <?php if (empty($myHackathons)): ?>
                        <p class="text-muted text-center py-3">No hackathons posted yet.</p>
                    <?php else: ?>
                        <?php foreach($myHackathons as $h): ?>
                        <div class="p-3 border rounded mb-2">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <strong class="small"><?= htmlspecialchars($h['title']) ?></strong><br>
                                    <small class="text-muted"><?= date('d M Y', strtotime($h['start_date'])) ?></small>
                                </div>
                                <?php
                                    $bc = match($h['status']) {
                                        'upcoming'  => 'bg-primary',
                                        'active'    => 'bg-success',
                                        'completed' => 'bg-secondary',
                                        default     => 'bg-light text-dark'
                                    };
                                ?>
                                <span class="badge <?= $bc ?>"><?= ucfirst($h['status']) ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pricing info card -->
            <?php if ($_SESSION['user_plan'] === 'free'): ?>
            <div class="card mt-3 border-warning">
                <div class="card-body p-3 text-center">
                    <i class="bi bi-star-fill text-warning fs-4"></i>
                    <h6 class="fw-bold mt-2">Upgrade to Pro</h6>
                    <p class="text-muted small mb-2">Post paid hackathons, get featured listing and priority support.</p>
                    <a href="pricing.php" class="btn btn-warning btn-sm w-100">View Pro Plans</a>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

