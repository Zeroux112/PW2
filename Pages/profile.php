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
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Profile Settings | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
  </head>
  <body>
    <header>
      <p><a href="student-home.php" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="student-home.php">Home</a>
        <a href="report-lost.html">File for Lost Item</a>
        <a href="report-found.html">File for Found Item</a>
        <a href="items.html">Lost Items</a>
        <a href="claim.html">Claim a Finding</a>
        <a href="profile.php" aria-current="page">Profile Settings</a>
      </nav>
    </header>
    <main>
      <section class="box form-section">
        <h1>Profile Settings</h1>
        <form class="profile-actions" method="post" action="logout.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
          />
          <p>
            <a href="my-reports.html">My Reports</a> |
            <a href="notifications.html">Notifications</a> |
            <button type="submit">Log Out</button>
          </p>
        </form>
        <h2>Change email</h2>
        <form method="post" onsubmit="return false;">
          <label for="email">New email address</label>
          <input id="email" name="email" type="email" required />
          <label for="email-password">Current password</label>
          <input
            id="email-password"
            name="current_password"
            type="password"
            autocomplete="current-password"
            required
          />
          <button type="submit" name="action" value="email">
            Update email
          </button>
        </form>
        <h2>Change password</h2>
        <form method="post" onsubmit="return false;">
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
          <button type="submit" name="action" value="password">
            Update password
          </button>
        </form>
      </section>
    </main>
    <footer>
      <h4 class="author">Md Nafis Bin Siddiquei and Robin Kuri | 2026</h4>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
    </footer>
  </body>
</html>
