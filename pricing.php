<?php
session_start();
require 'security.php';
require 'db.php';
require 'audit.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$success = '';
// Simulate upgrade (concept demo)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upgrade'])) {
    verify_csrf_or_die();

    $plan = $_POST['plan'];
    $pdo->prepare("UPDATE users SET plan = 'pro' WHERE id = ?")->execute([$_SESSION['user_id']]);
    $_SESSION['user_plan'] = 'pro';

    // Log payment
    $amount = $plan === 'monthly' ? 99 : 799;
    $pdo->prepare("INSERT INTO payments (user_id, amount, type, status, transaction_id) VALUES (?, ?, 'pro_plan', 'success', ?)")
        ->execute([$_SESSION['user_id'], $amount, 'TXN'.time()]);

    audit_log($pdo, 'plan_upgraded_to_pro', ['billing_cycle' => $plan, 'amount' => $amount]);
    $success = "You are now a Pro member! Enjoy unlimited features.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Pricing - HackMatch</title>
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
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-5">

    <?php if ($success): ?>
        <div class="alert alert-success text-center fw-bold"><?= $success ?></div>
    <?php endif; ?>

    <div class="text-center mb-5">
        <h3 class="fw-bold">Simple, Transparent Pricing</h3>
        <p class="text-muted">Choose a plan that works for you. Upgrade anytime.</p>
    </div>

    <div class="row justify-content-center g-4">

        <!-- Free Plan -->
        <div class="col-md-4">
            <div class="card h-100 text-center">
                <div class="card-body p-4">
                    <h5 class="fw-bold">Free</h5>
                    <div class="display-5 fw-bold my-3">₹0</div>
                    <p class="text-muted small">Perfect for getting started</p>
                    <hr>
                    <ul class="list-unstyled text-start mb-4">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Browse all hackathons</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Join up to 2 teams</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Basic profile</li>
                        <li class="mb-2"><i class="bi bi-x-circle-fill text-danger me-2"></i>Featured in search</li>
                        <li class="mb-2"><i class="bi bi-x-circle-fill text-danger me-2"></i>Post paid hackathons</li>
                        <li class="mb-2"><i class="bi bi-x-circle-fill text-danger me-2"></i>Pro badge</li>
                    </ul>
                    <?php if ($_SESSION['user_plan'] === 'free'): ?>
                        <button class="btn btn-outline-secondary w-100" disabled>Current Plan</button>
                    <?php else: ?>
                        <button class="btn btn-outline-secondary w-100" disabled>Basic Plan</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Pro Monthly -->
        <div class="col-md-4">
            <div class="card h-100 text-center border-primary shadow">
                <div class="card-header bg-primary text-white fw-bold py-2">
                    ⭐ Most Popular
                </div>
                <div class="card-body p-4">
                    <h5 class="fw-bold">Pro Monthly</h5>
                    <div class="display-5 fw-bold my-3">₹99<span class="fs-6 text-muted">/mo</span></div>
                    <p class="text-muted small">Best for active participants</p>
                    <hr>
                    <ul class="list-unstyled text-start mb-4">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Everything in Free</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Unlimited teams</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Featured in search results</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Post paid hackathons</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Pro badge on profile</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Priority support</li>
                    </ul>
                    <?php if ($_SESSION['user_plan'] === 'pro'): ?>
                        <button class="btn btn-success w-100" disabled><i class="bi bi-check"></i> Active Plan</button>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="plan" value="monthly">
                            <button name="upgrade" class="btn btn-primary w-100">Get Pro Monthly</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Pro Annual -->
        <div class="col-md-4">
            <div class="card h-100 text-center">
                <div class="card-body p-4">
                    <h5 class="fw-bold">Pro Annual</h5>
                    <div class="display-5 fw-bold my-3">₹799<span class="fs-6 text-muted">/yr</span></div>
                    <p class="text-muted small">Save ₹389 vs monthly</p>
                    <hr>
                    <ul class="list-unstyled text-start mb-4">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Everything in Pro Monthly</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Full year access</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Best value</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Early access to new features</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Dedicated profile boost</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Certificate of achievement</li>
                    </ul>
                    <?php if ($_SESSION['user_plan'] === 'pro'): ?>
                        <button class="btn btn-success w-100" disabled><i class="bi bi-check"></i> Active Plan</button>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="plan" value="annual">
                            <button name="upgrade" class="btn btn-outline-primary w-100">Get Pro Annual</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Revenue model note for examiner -->
    <div class="card mt-5 bg-light border-0">
        <div class="card-body p-4 text-center">
            <h6 class="fw-bold text-muted mb-3">Platform Revenue Model</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="p-3 bg-white rounded border">
                        <div class="fw-bold text-primary">Pro Subscriptions</div>
                        <small class="text-muted">₹99/month per user</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-white rounded border">
                        <div class="fw-bold text-success">Hackathon Listings</div>
                        <small class="text-muted">₹499–₹2,999 per event</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-white rounded border">
                        <div class="fw-bold text-warning">Sponsor Placements</div>
                        <small class="text-muted">₹5,000–₹50,000 per campaign</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

