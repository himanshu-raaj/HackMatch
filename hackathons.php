<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Filters
$search   = isset($_GET['search']) ? trim($_GET['search']) : '';
$status   = isset($_GET['status']) ? $_GET['status'] : '';
$fee_type = isset($_GET['fee_type']) ? $_GET['fee_type'] : '';

$query  = "SELECT h.*, u.name as organizer_name FROM hackathons h JOIN users u ON h.organizer_id = u.id WHERE 1=1";
$params = [];

if ($search) {
    $query .= " AND h.title LIKE ?";
    $params[] = "%$search%";
}
if ($status) {
    $query .= " AND h.status = ?";
    $params[] = $status;
}
if ($fee_type === 'free') {
    $query .= " AND h.entry_fee = 0";
} elseif ($fee_type === 'paid') {
    $query .= " AND h.entry_fee > 0";
}

$query .= " ORDER BY h.start_date ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$hackathons = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Hackathons - HackMatch</title>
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
                <li class="nav-item"><a class="nav-link active" href="hackathons.php">Hackathons</a></li>
                <li class="nav-item"><a class="nav-link" href="find-teammates.php">Find Teammates</a></li>
                <?php if ($_SESSION['user_role'] === 'organizer' || $_SESSION['user_role'] === 'admin'): ?>
                <li class="nav-item"><a class="nav-link" href="post-hackathon.php">Post Hackathon</a></li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link" href="profile.php"><i class="bi bi-person-circle"></i> <?= htmlspecialchars($_SESSION['user_name']) ?></a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4">

    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Browse Hackathons</h4>
            <p class="text-muted mb-0">Discover upcoming competitions and find your next challenge</p>
        </div>
        <?php if ($_SESSION['user_role'] === 'organizer' || $_SESSION['user_role'] === 'admin'): ?>
        <a href="post-hackathon.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Post Hackathon</a>
        <?php endif; ?>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search hackathons..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="upcoming" <?= $status==='upcoming'?'selected':'' ?>>Upcoming</option>
                        <option value="active"   <?= $status==='active'?'selected':'' ?>>Active</option>
                        <option value="completed"<?= $status==='completed'?'selected':'' ?>>Completed</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="fee_type" class="form-select">
                        <option value="">All Types</option>
                        <option value="free" <?= $fee_type==='free'?'selected':'' ?>>Free</option>
                        <option value="paid" <?= $fee_type==='paid'?'selected':'' ?>>Paid</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                    <a href="hackathons.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Results count -->
    <p class="text-muted mb-3 small"><?= count($hackathons) ?> hackathon(s) found</p>

    <!-- Hackathon Cards -->
    <?php if (empty($hackathons)): ?>
        <div class="text-center py-5">
            <i class="bi bi-search fs-1 text-muted"></i>
            <h5 class="mt-3 text-muted">No hackathons found</h5>
            <p class="text-muted">Try adjusting your filters or check back later.</p>
        </div>
    <?php else: ?>
    <div class="row g-4">
        <?php foreach($hackathons as $h): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 teammate-card">
                <div class="card-body">
                    <!-- Status Badge -->
                    <div class="d-flex justify-content-between align-items-start mb-2">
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
                            <span class="badge bg-warning text-dark">₹<?= number_format($h['entry_fee'], 0) ?></span>
                        <?php else: ?>
                            <span class="badge bg-success">Free</span>
                        <?php endif; ?>
                    </div>

                    <h5 class="fw-bold mb-1"><?= htmlspecialchars($h['title']) ?></h5>
                    <p class="text-muted small mb-3"><?= htmlspecialchars(substr($h['description'], 0, 90)) ?>...</p>

                    <div class="small text-muted mb-1">
                        <i class="bi bi-calendar3"></i>
                        <?= date('d M Y', strtotime($h['start_date'])) ?> — <?= date('d M Y', strtotime($h['end_date'])) ?>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-person"></i> Organized by <?= htmlspecialchars($h['organizer_name']) ?>
                    </div>
                </div>
                <div class="card-footer bg-white border-top-0 pt-0 pb-3 px-3">
                    <a href="hackathon-detail.php?id=<?= $h['id'] ?>" class="btn btn-outline-primary w-100">View Details</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

