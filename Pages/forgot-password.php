<?php

session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off'
]);

require_once __DIR__ . '/../Includes/db.php';

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = $_SESSION['password_reset_success'] ?? '';
unset($_SESSION['password_reset_success']);

$showResetForm = !empty($_SESSION['password_reset_user_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'The request could not be verified. Refresh and try again.';
    } elseif ($action === 'request') {
        $email = trim(
            is_string($_POST['email'] ?? null) ? $_POST['email'] : ''
        );

        unset($_SESSION['password_reset_user_id']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        } else {
            try {
                $statement = $pdo->prepare(
                    'SELECT user_id
                     FROM users
                     WHERE email = :email
                     LIMIT 1'
                );

                $statement->execute(['email' => $email]);
                $user = $statement->fetch();

                if (!$user) {
                    $errors[] = 'This email is not registered.';
                } else {
                    session_regenerate_id(true);

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    $_SESSION['password_reset_user_id'] =
                        (int) $user['user_id'];

                    header('Location: forgot-password.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Password reset lookup error: ' . $e->getCode());
                $errors[] = 'The request could not be completed. Try again later.';
            }
        }
    } elseif ($action === 'reset') {
        $userId = (int) ($_SESSION['password_reset_user_id'] ?? 0);
        $password = is_string($_POST['new_password'] ?? null)
            ? $_POST['new_password']
            : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null)
            ? $_POST['confirm_password']
            : '';

        if (!$userId) {
            $errors[] = 'Enter your registered email first.';
        }

        if (
            mb_strlen($password) < 8
            || !preg_match('/[A-Z]/', $password)
            || !preg_match('/[0-9]/', $password)
            || !preg_match('/[\p{P}\p{S}]/u', $password)
            || strlen($password) > 72
            || strpos($password, "\0") !== false
        ) {
            $errors[] = 'Use at least 8 characters, one uppercase letter, '
                . 'one number, and one symbol. Maximum 72 bytes.';
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'The passwords do not match.';
        }

        if (empty($errors)) {
            try {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $statement = $pdo->prepare(
                    'UPDATE users
                     SET password_hash = :password_hash
                     WHERE user_id = :user_id'
                );

                $statement->execute([
                    'password_hash' => $passwordHash,
                    'user_id' => $userId
                ]);

                unset($_SESSION['password_reset_user_id']);

                $_SESSION['password_reset_success'] =
                    'Password changed. You can now log in.';

                header('Location: forgot-password.php?reset=done');
                exit;
            } catch (PDOException $e) {
                error_log('Password reset update error: ' . $e->getCode());
                $errors[] = 'The password could not be changed. Try again later.';
            }
        }
    } else {
        $errors[] = 'Invalid request.';
    }
}

$showResetForm = !empty($_SESSION['password_reset_user_id']);
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Forgot Password | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header>
      <p><a href="../index.html" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="../index.html">Home</a>
        <a href="login.php">Student Login</a>
        <a href="signup.php">Sign Up</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>Forgot Password</h1>

        <?php if ($success !== ''): ?>
          <p role="status"><?= escape($success) ?></p>
        <?php endif; ?>

        <?php foreach ($errors as $error): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php endforeach; ?>

        <?php if (!$showResetForm): ?>
          <form method="post" action="forgot-password.php">
            <input
              type="hidden"
              name="csrf_token"
              value="<?= escape($_SESSION['csrf_token']) ?>"
            />
            <input type="hidden" name="action" value="request" />

            <label for="email">Registered email address</label>
            <input
              id="email"
              name="email"
              type="email"
              maxlength="254"
              required
            />

            <button type="submit">Request reset</button>
          </form>
        <?php else: ?>
          <form method="post" action="forgot-password.php">
            <input
              type="hidden"
              name="csrf_token"
              value="<?= escape($_SESSION['csrf_token']) ?>"
            />
            <input type="hidden" name="action" value="reset" />

            <label for="new-password">New password</label>
            <input
              id="new-password"
              name="new_password"
              type="password"
              minlength="8"
              autocomplete="new-password"
              required
            />

            <label for="confirm-password">Confirm new password</label>
            <input
              id="confirm-password"
              name="confirm_password"
              type="password"
              minlength="8"
              autocomplete="new-password"
              required
            />

            <button type="submit">Reset password</button>
          </form>
        <?php endif; ?>

        <p><a href="login.php">Back to Student Login</a></p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>