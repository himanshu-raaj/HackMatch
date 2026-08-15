<?php
require 'security.php';
require 'db.php';

$error = '';
$success = '';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    $bio = trim($_POST['bio'] ?? '');
    $skills = isset($_POST['skills']) && is_array($_POST['skills']) ? $_POST['skills'] : [];

    $allowedRoles = ['user', 'organizer'];
    if (!in_array($role, $allowedRoles, true)) {
        $role = 'user';
    }

    if ($name === '' || $email === '' || $password === '') {
        $error = 'All required fields must be filled.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $error = 'This email is already registered.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password, role, bio) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$name, $email, $hashed, $role, $bio]);
            $userId = (int)$pdo->lastInsertId();

            if (!empty($skills)) {
                $skillStmt = $pdo->prepare('INSERT INTO user_skills (user_id, skill_name) VALUES (?, ?)');
                foreach ($skills as $skill) {
                    $skillName = trim((string)$skill);
                    if ($skillName !== '') {
                        $skillStmt->execute([$userId, $skillName]);
                    }
                }
            }

            $success = 'Account created successfully. Please login.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - HackMatch</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #081321;
            --surface: #ffffff;
            --line: #d2def1;
            --text: #152b47;
            --muted: #637b9e;
            --primary: #1ea896;
            --primary-dark: #147f72;
            --accent: #ffb703;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Plus Jakarta Sans", "Segoe UI", sans-serif;
            color: var(--text);
            min-height: 100vh;
            display: grid;
            grid-template-columns: 0.95fr 1.05fr;
            background:
                radial-gradient(circle at 8% 10%, rgba(30,168,150,.22), transparent 35%),
                radial-gradient(circle at 100% 100%, rgba(255,183,3,.20), transparent 34%),
                linear-gradient(160deg, #06111e 0%, #0c2339 56%, #12304f 100%);
        }
        .left {
            padding: 44px;
            color: #e8f3ff;
            display: flex;
            align-items: center;
        }
        .left h1 {
            font-family: "Space Grotesk", sans-serif;
            font-size: clamp(34px, 4.8vw, 52px);
            line-height: 1.06;
            margin: 0 0 12px;
            letter-spacing: -0.6px;
        }
        .left p { color: #c4d5ea; max-width: 500px; }
        .brand {
            font-family: "Space Grotesk", sans-serif;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 20px;
        }
        .brand span { color: var(--accent); }
        .stats { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 10px; margin-top: 18px; max-width: 540px; }
        .stat {
            border: 1px solid rgba(180, 205, 236, .25);
            border-radius: 12px;
            background: rgba(20, 44, 75, .56);
            padding: 11px;
        }
        .stat b { display: block; font-size: 21px; color: #eff8ff; font-family: "Space Grotesk", sans-serif; }
        .stat span { font-size: 12px; color: #c9d8ed; }

        .right {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }
        .card {
            width: 100%;
            max-width: 760px;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 22px;
            box-shadow: 0 20px 46px rgba(3, 13, 30, 0.35);
        }
        .head h2 {
            margin: 0 0 6px;
            font-family: "Space Grotesk", sans-serif;
            font-size: 34px;
            letter-spacing: -0.3px;
        }
        .head p { margin: 0; color: var(--muted); }
        .head p a { color: var(--primary); font-weight: 700; text-decoration: none; }

        .alert { border-radius: 12px; padding: 10px 12px; font-size: 14px; margin-top: 14px; }
        .danger { background: #fdecf0; color: #a4384b; border: 1px solid #f2cad2; }
        .success { background: #eaf9f2; color: #227c4b; border: 1px solid #c6ecd8; }

        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 12px; }
        .field label { display: block; font-size: 13px; font-weight: 700; color: #3f5679; margin-bottom: 6px; }
        .field input, .field textarea, .field select {
            width: 100%; border: 1px solid #c9d7ee; border-radius: 10px; padding: 10px 12px; font-size: 14px; font-family: inherit;
        }
        .field textarea { resize: vertical; min-height: 86px; }
        .field input:focus, .field textarea:focus, .field select:focus {
            outline: none; border-color: #74bfb4; box-shadow: 0 0 0 3px rgba(30, 168, 150, .16);
        }

        .skills-wrap { margin-top: 14px; }
        .skills-grid { display: flex; flex-wrap: wrap; gap: 8px; }
        .skills-grid input { display: none; }
        .skills-grid label {
            border: 1px solid #c7d5ea; color: #456183; border-radius: 999px; padding: 7px 12px; font-size: 13px; cursor: pointer; transition: .16s ease;
            background: #f6f9ff;
        }
        .skills-grid input:checked + label {
            border-color: #2aa795;
            background: #dff6f2;
            color: #0f7a6c;
            font-weight: 700;
        }

        .btn {
            width: 100%; margin-top: 16px; border: 1px solid var(--primary); border-radius: 11px;
            background: linear-gradient(135deg, #1fb8a5, var(--primary)); color: #fff; font-size: 15px; font-weight: 700; padding: 11px;
            cursor: pointer;
        }
        .btn:hover { background: linear-gradient(135deg, var(--primary-dark), var(--primary)); }

        @media (max-width: 1000px) {
            body { grid-template-columns: 1fr; }
            .left { padding: 26px 18px 6px; }
            .right { padding: 10px 12px 24px; }
        }
        @media (max-width: 700px) {
            .grid { grid-template-columns: 1fr; }
            .card { padding: 16px; }
            .stats { grid-template-columns: 1fr; max-width: 100%; }
        }
    </style>
</head>
<body>
    <section class="left">
        <div>
            <div class="brand">Hack<span>Match</span></div>
            <h1>Start your profile and find serious teammates.</h1>
            <p>Join as a participant or organizer, add your skills, and start building teams for upcoming hackathons.</p>
            <div class="stats">
                <div class="stat"><b>3.5k+</b><span>Builders</span></div>
                <div class="stat"><b>420+</b><span>Hackathons</span></div>
                <div class="stat"><b>12k+</b><span>Matches</span></div>
            </div>
        </div>
    </section>

    <section class="right">
        <div class="card">
            <div class="head">
                <h2>Create account</h2>
                <p>Already have an account? <a href="login.php">Sign in</a></p>
            </div>

            <?php if ($error): ?>
                <div class="alert danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert success"><?= htmlspecialchars($success) ?> <a href="login.php">Login</a></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">

                <div class="grid">
                    <div class="field">
                        <label>Full Name</label>
                        <input type="text" name="name" required>
                    </div>
                    <div class="field">
                        <label>Email</label>
                        <input type="email" name="email" required>
                    </div>
                </div>

                <div class="grid">
                    <div class="field">
                        <label>Password</label>
                        <input type="password" name="password" required>
                    </div>
                    <div class="field">
                        <label>Confirm Password</label>
                        <input type="password" name="confirm_password" required>
                    </div>
                </div>

                <div class="grid">
                    <div class="field">
                        <label>Account Type</label>
                        <select name="role">
                            <option value="user">Participant</option>
                            <option value="organizer">Organizer</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Bio</label>
                        <textarea name="bio" placeholder="What do you build? What role are you looking for?"></textarea>
                    </div>
                </div>

                <div class="skills-wrap">
                    <div class="field"><label>Skills</label></div>
                    <div class="skills-grid">
                        <input type="checkbox" id="sk1" name="skills[]" value="PHP"><label for="sk1">PHP</label>
                        <input type="checkbox" id="sk2" name="skills[]" value="Python"><label for="sk2">Python</label>
                        <input type="checkbox" id="sk3" name="skills[]" value="JavaScript"><label for="sk3">JavaScript</label>
                        <input type="checkbox" id="sk4" name="skills[]" value="React"><label for="sk4">React</label>
                        <input type="checkbox" id="sk5" name="skills[]" value="Machine Learning"><label for="sk5">Machine Learning</label>
                        <input type="checkbox" id="sk6" name="skills[]" value="UI/UX Design"><label for="sk6">UI/UX Design</label>
                        <input type="checkbox" id="sk7" name="skills[]" value="Android"><label for="sk7">Android</label>
                        <input type="checkbox" id="sk8" name="skills[]" value="Flutter"><label for="sk8">Flutter</label>
                        <input type="checkbox" id="sk9" name="skills[]" value="Node.js"><label for="sk9">Node.js</label>
                        <input type="checkbox" id="sk10" name="skills[]" value="MySQL"><label for="sk10">MySQL</label>
                        <input type="checkbox" id="sk11" name="skills[]" value="Blockchain"><label for="sk11">Blockchain</label>
                        <input type="checkbox" id="sk12" name="skills[]" value="Data Science"><label for="sk12">Data Science</label>
                    </div>
                </div>

                <button type="submit" class="btn">Create Account</button>
            </form>
        </div>
    </section>
</body>
</html>




