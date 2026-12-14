<?php

session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off'
]);

require_once __DIR__ . '/../Includes/db.php';

function postedValue($name)
{
    $value = $_POST[$name] ?? '';

    return is_string($value) ? $value : '';
}

function escape($value)
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$studentId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = trim(postedValue('student_id'));
    $password = postedValue('password');

    if (!hash_equals($_SESSION['csrf_token'], postedValue('csrf_token'))) {
        $error = 'Your form could not be verified. Refresh and try again.';
    } elseif (
        $studentId === ''
        || mb_strlen($studentId) > 50
        || $password === ''
        || strlen($password) > 72
        || strpos($password, "\0") !== false
    ) {
        $error = 'Invalid student ID or password.';
    } else {
        try {
            $statement = $pdo->prepare(
                'SELECT user_id, name, password_hash, role
                 FROM users
                 WHERE student_id = :student_id'
            );

            $statement->execute([
                'student_id' => $studentId
            ]);

            $user = $statement->fetch();

            if (
                $user
                && password_verify($password, $user['password_hash'])
                && $user['role'] === 'student'
            ) {
                session_regenerate_id(true);

                $_SESSION = [
                    'user_id' => (int) $user['user_id'],
                    'name' => $user['name'],
                    'role' => $user['role'],
                    'csrf_token' => bin2hex(random_bytes(32))
                ];

                header('Location: student-home.php');
                exit;
            }

            $error = 'Invalid student ID or password.';
        } catch (PDOException $e) {
            error_log('Login database error: ' . $e->getCode());
            $error = 'Login could not be completed. Try again later.';
        }
    }
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Login | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header>
      <p><a href="../index.html" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="../index.html">Home</a>
        <a href="login.php" aria-current="page">Student Login</a>
        <a href="signup.php">Sign Up</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>Student Login</h1>

        <?php if ($error !== ''): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php endif; ?>

        <form method="post" action="login.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />

          <label for="student-id">Student ID</label>
          <input
            id="student-id"
            name="student_id"
            autocomplete="username"
            maxlength="50"
            value="<?= escape($studentId) ?>"
            required
          />

          <label for="password">Password</label>
          <input
            id="password"
            name="password"
            type="password"
            autocomplete="current-password"
            required
          />

          <button type="submit">Log in</button>
        </form>

        <p><a href="forgot-password.php">Forgot Password</a></p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
