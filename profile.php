<?php
session_start();
require 'security.php';
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId  = $_SESSION['user_id'];
$success = '';
$error   = '';

// Fetch current user
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Fetch current skills
$skillStmt = $pdo->prepare("SELECT skill_name FROM user_skills WHERE user_id = ?");
$skillStmt->execute([$userId]);
$currentSkills = $skillStmt->fetchAll(PDO::FETCH_COLUMN);

$allSkills = ['PHP','Python','JavaScript','React','Node.js','Vue.js','MySQL','MongoDB',
              'Machine Learning','Data Science','UI/UX Design','Figma','Android','Flutter',
              'Blockchain','DevOps','Docker','AWS','Cybersecurity','C++','Java','Swift'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $name     = trim($_POST['name']);
    $bio      = trim($_POST['bio']);
    $skills   = isset($_POST['skills']) ? $_POST['skills'] : [];
    $password = $_POST['new_password'];
    $confirm  = $_POST['confirm_password'];

    if (empty($name)) {
        $error = "Name cannot be empty.";
    } elseif (!empty($password) && $password !== $confirm) {
        $error = "Passwords do not match.";
    } elseif (!empty($password) && strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        // Update basic info
        if (!empty($password)) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET name=?, bio=?, password=? WHERE id=?")
                ->execute([$name, $bio, $hashed, $userId]);
        } else {
            $pdo->prepare("UPDATE users SET name=?, bio=? WHERE id=?")
                ->execute([$name, $bio, $userId]);
        }

        // Update skills — delete old, insert new
        $pdo->prepare("DELETE FROM user_skills WHERE user_id = ?")->execute([$userId]);
        if (!empty($skills)) {
            $ins = $pdo->prepare("INSERT INTO user_skills (user_id, skill_name) VALUES (?, ?)");
            foreach ($skills as $sk) {
                if (!empty(trim($sk))) $ins->execute([$userId, trim($sk)]);
            }
        }

        $_SESSION['user_name'] = $name;
        $success = "Profile updated successfully!";

        // Refresh data
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $skillStmt->execute([$userId]);
        $currentSkills = $skillStmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Profile — HackMatch</title>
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
        .avatar-circle { width: 80px; height: 80px; background: linear-gradient(135deg, #4f7cff, #7c3aed); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: #fff; font-family: 'Syne', sans-serif; font-weight: 800; }
        .form-control, .form-select { border-radius: 10px; border: 1px solid #dde3f0; padding: 11px 14px; font-size: 14px; }
        .form-control:focus { border-color: #4f7cff; box-shadow: 0 0 0 3px rgba(79,124,255,0.1); }
        .btn-save { background: linear-gradient(135deg, #4f7cff, #6366f1); border: none; border-radius: 10px; color: #fff; font-family: 'Syne', sans-serif; font-weight: 700; padding: 11px 28px; font-size: 14px; transition: all 0.2s; box-shadow: 0 4px 16px rgba(79,124,255,0.3); }
        .btn-save:hover { opacity: 0.9; transform: translateY(-1px); }
        .skill-checkbox { display: none; }
        .skill-label { display: inline-block; padding: 6px 14px; border-radius: 20px; border: 1.5px solid #dde3f0; font-size: 13px; cursor: pointer; margin: 4px; transition: all 0.15s; color: #6b7a99; background: #fff; }
        .skill-checkbox:checked + .skill-label { background: #4f7cff; border-color: #4f7cff; color: #fff; }
        .plan-badge-free { background: #f0f4ff; color: #4f7cff; border: 1px solid #c7d7ff; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .plan-badge-pro  { background: linear-gradient(135deg, #fbbf24, #f59e0b); color: #fff; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; }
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
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item"><a class="nav-link active" href="profile.php"><i class="bi bi-person-circle"></i> Profile</a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-4" style="max-width:900px;">

    <!-- Profile Header -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body p-4 d-flex align-items-center gap-4">
            <div class="avatar-circle"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
            <div>
                <h5 class="fw-bold mb-1" style="font-family:'Syne',sans-serif;"><?= htmlspecialchars($user['name']) ?></h5>
                <div class="text-muted small mb-2"><?= htmlspecialchars($user['email']) ?> &nbsp;·&nbsp; <?= ucfirst($user['role']) ?></div>
                <?php if ($user['plan'] === 'pro'): ?>
                    <span class="plan-badge-pro">⭐ Pro Member</span>
                <?php else: ?>
                    <span class="plan-badge-free">Free Plan</span>
                    <a href="pricing.php" class="ms-2 small text-primary">Upgrade to Pro →</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success d-flex align-items-center gap-2 mb-4">
            <i class="bi bi-check-circle-fill"></i> <?= $success ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger mb-4"><?= $error ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
        <div class="row g-4">

            <!-- Left: Basic Info -->
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><i class="bi bi-person me-2"></i>Basic Information</div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-medium small">Full Name</label>
                            <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-medium small">Email Address</label>
                            <input type="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" disabled>
                            <small class="text-muted">Email cannot be changed.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-medium small">Bio</label>
                            <textarea name="bio" class="form-control" rows="4" placeholder="Tell others about yourself — your background, interests, and what you're looking for in a team..."><?= htmlspecialchars($user['bio']) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Password -->
            <div class="col-md-6">
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><i class="bi bi-lock me-2"></i>Change Password</div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-medium small">New Password</label>
                            <input type="password" name="new_password" class="form-control" placeholder="Leave blank to keep current">
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-medium small">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" placeholder="Repeat new password">
                        </div>
                    </div>
                </div>

                <!-- Account Stats -->
                <div class="card shadow-sm">
                    <div class="card-header"><i class="bi bi-bar-chart me-2"></i>Account Stats</div>
                    <div class="card-body p-4">
                        <?php
                            $teamCount = $pdo->prepare("SELECT COUNT(*) FROM team_members WHERE user_id = ? AND status = 'accepted'");
                            $teamCount->execute([$userId]);
                            $teams = $teamCount->fetchColumn();

                            $regCount = $pdo->prepare("SELECT COUNT(*) FROM hackathon_registrations WHERE user_id = ?");
                            $regCount->execute([$userId]);
                            $regs = $regCount->fetchColumn();

                            $invCount = $pdo->prepare("SELECT COUNT(*) FROM team_members WHERE user_id = ? AND status = 'pending'");
                            $invCount->execute([$userId]);
                            $invites = $invCount->fetchColumn();
                        ?>
                        <div class="row text-center g-2">
                            <div class="col-4">
                                <div class="p-2 rounded" style="background:#f0f4ff;">
                                    <div style="font-size:22px;font-weight:800;color:#4f7cff;font-family:'Syne',sans-serif;"><?= $teams ?></div>
                                    <div class="text-muted" style="font-size:11px;">Teams Joined</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2 rounded" style="background:#f0fdf4;">
                                    <div style="font-size:22px;font-weight:800;color:#10b981;font-family:'Syne',sans-serif;"><?= $regs ?></div>
                                    <div class="text-muted" style="font-size:11px;">Hackathons</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2 rounded" style="background:#fffbeb;">
                                    <div style="font-size:22px;font-weight:800;color:#f59e0b;font-family:'Syne',sans-serif;"><?= $invites ?></div>
                                    <div class="text-muted" style="font-size:11px;">Pending Invites</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Skills -->
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header"><i class="bi bi-code-slash me-2"></i>Skills & Technologies</div>
                    <div class="card-body p-4">
                        <p class="text-muted small mb-3">Select all technologies you are comfortable working with. These will be shown to potential teammates.</p>
                        <div>
                            <?php foreach($allSkills as $skill): ?>
                                <input type="checkbox" class="skill-checkbox" name="skills[]"
                                       id="skill_<?= str_replace(['/','.',' '], '_', $skill) ?>"
                                       value="<?= htmlspecialchars($skill) ?>"
                                       <?= in_array($skill, $currentSkills) ? 'checked' : '' ?>>
                                <label class="skill-label" for="skill_<?= str_replace(['/','.',' '], '_', $skill) ?>">
                                    <?= htmlspecialchars($skill) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Save -->
            <div class="col-12 d-flex justify-content-end">
                <button type="submit" class="btn-save">
                    <i class="bi bi-check2 me-1"></i> Save Changes
                </button>
            </div>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

