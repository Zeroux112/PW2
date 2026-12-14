<?php

session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off'
]);

if (
    empty($_SESSION['user_id'])
    || ($_SESSION['role'] ?? '') !== 'student'
) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../Includes/db.php';

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$success = $_SESSION['profile_success'] ?? '';
unset($_SESSION['profile_success']);

try {
    $statement = $pdo->prepare(
        'SELECT name, student_id, email, phone, password_hash
         FROM users
         WHERE user_id = :user_id'
    );
    $statement->execute(['user_id' => $_SESSION['user_id']]);
    $account = $statement->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Account details lookup error: ' . $e->getCode());
}

if (!$account) {
    http_response_code(500);
    exit('Account details are unavailable. Please try again later.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'The request could not be verified. Refresh and try again.';
    } elseif (!is_string($action)) {
        $error = 'Invalid request.';
    } elseif ($action === 'email') {
        $newEmail = trim(
            is_string($_POST['email'] ?? null) ? $_POST['email'] : ''
        );
        $currentPassword = is_string($_POST['current_password'] ?? null)
            ? $_POST['current_password']
            : '';

        if (
            !filter_var($newEmail, FILTER_VALIDATE_EMAIL)
            || mb_strlen($newEmail) > 254
        ) {
            $error = 'Enter a valid email address.';
        } elseif (!password_verify($currentPassword, $account['password_hash'])) {
            $error = 'Your current password is incorrect.';
        } elseif (strcasecmp($newEmail, $account['email']) === 0) {
            $error = 'That is already the email address on your account.';
        } else {
            try {
                $statement = $pdo->prepare(
                    'UPDATE users
                     SET email = :email
                     WHERE user_id = :user_id'
                );

                $statement->execute([
                    'email' => $newEmail,
                    'user_id' => $_SESSION['user_id']
                ]);

                $_SESSION['profile_success'] =
                    'Your email address was updated.';

                header('Location: profile.php');
                exit;
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $error = 'That email address is already used by another account.';
                } else {
                    error_log('Email update error: ' . $e->getCode());
                    $error = 'The email address could not be updated. Try again later.';
                }
            }
        }
    } elseif ($action === 'password') {
        $currentPassword = is_string($_POST['current_password'] ?? null)
            ? $_POST['current_password']
            : '';
        $newPassword = is_string($_POST['new_password'] ?? null)
            ? $_POST['new_password']
            : '';

        if (!password_verify($currentPassword, $account['password_hash'])) {
            $error = 'Your current password is incorrect.';
        } elseif (
            mb_strlen($newPassword) < 8
            || !preg_match('/[A-Z]/', $newPassword)
            || !preg_match('/[0-9]/', $newPassword)
            || !preg_match('/[\p{P}\p{S}]/u', $newPassword)
            || strlen($newPassword) > 72
            || strpos($newPassword, "\0") !== false
        ) {
            $error = 'Use at least 8 characters, one uppercase letter, '
                . 'one number, and one symbol. Maximum 72 bytes.';
        } else {
            try {
                $newPasswordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $statement = $pdo->prepare(
                    'UPDATE users
                     SET password_hash = :password_hash
                     WHERE user_id = :user_id'
                );

                $statement->execute([
                    'password_hash' => $newPasswordHash,
                    'user_id' => $_SESSION['user_id']
                ]);

                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['profile_success'] =
                    'Your password was updated.';

                header('Location: profile.php');
                exit;
            } catch (PDOException $e) {
                error_log('Password update error: ' . $e->getCode());
                $error = 'The password could not be updated. Try again later.';
            }
        }
    } else {
        $error = 'Invalid request.';
    }
}

$accountFields = [
    'name' => 'Name',
    'student_id' => 'Student ID',
    'email' => 'Email',
    'phone' => 'Phone'
];
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Profile Settings | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header>
      <p><a href="student-home.php" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="student-home.php">Home</a>
        <a href="report-lost.php">File for Lost Item</a>
        <a href="report-found.php">File for Found Item</a>
        <a href="items.php">Lost Items</a>
        <a href="claim.php">Claim a Finding</a>
        <a href="profile.php" aria-current="page">Profile</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>Profile Settings</h1>

        <?php if ($success !== ''): ?>
          <p role="status"><?= escape($success) ?></p>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php endif; ?>

        <section class="listing account-card" aria-labelledby="account-details">
          <h2 id="account-details">Account details</h2>
          <dl>
            <?php foreach ($accountFields as $field => $label): ?>
              <dt><?= escape($label) ?></dt>
              <dd><?= escape($account[$field]) ?></dd>
            <?php endforeach; ?>
          </dl>
        </section>

        <form class="profile-actions" method="post" action="logout.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />
          <p>
            <a href="my-reports.php">My Reports</a> |
            <a href="notifications.php">Notifications</a> |
            <button type="submit">Log Out</button>
          </p>
        </form>

        <h2>Change email</h2>
        <form method="post" action="profile.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />
          <input type="hidden" name="action" value="email" />

          <label for="email">New email address</label>
          <input
            id="email"
            name="email"
            type="email"
            maxlength="254"
            required
          />

          <label for="email-password">Current password</label>
          <input
            id="email-password"
            name="current_password"
            type="password"
            autocomplete="current-password"
            required
          />

          <button type="submit">Update email</button>
        </form>

        <h2>Change password</h2>
        <form method="post" action="profile.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />
          <input type="hidden" name="action" value="password" />

          <label for="current">Current password</label>
          <input
            id="current"
            name="current_password"
            type="password"
            autocomplete="current-password"
            required
          />

          <label for="new">New password</label>
          <input
            id="new"
            name="new_password"
            type="password"
            minlength="8"
            autocomplete="new-password"
            aria-describedby="rules"
            required
          />

          <p id="rules">
            At least 8 characters, one uppercase letter, one number, and one
            symbol.
          </p>

          <button type="submit">Update password</button>
        </form>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
