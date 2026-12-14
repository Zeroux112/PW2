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
    <title>Student Home | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header>
      <p><a href="student-home.php" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="student-home.php" aria-current="page">Home</a>
        <a href="report-lost.php">File for Lost Item</a>
        <a href="report-found.php">File for Found Item</a>
        <a href="items.php">Lost Items</a>
        <a href="claim.php">Claim a Finding</a>
        <a href="profile.php">Profile</a>
      </nav>
    </header>
    <main>
      <section class="intro">
        <div>
          <h1 class="intro-title">VU Kaunas Faculty Lost &amp; Found</h1>
          <p class="intro-text">
            Report missing belongings, look for matches, and arrange pickup on
            campus.
          </p>
          <p>
            <a href="report-lost.php">Report a lost item</a> |
            <a href="items.php">Browse items</a>
          </p>
        </div>
      </section>
      <section class="definition">
        <article class="box">
          <h2 class="lost-title">Your reports</h2>
          <p><a href="my-reports.php">View and manage your listings</a></p>
        </article>
        <article class="box">
          <h2 class="found-title">Notifications</h2>
          <p>
            <a href="notifications.php">Check claims and pickup updates</a>
          </p>
        </article>
      </section>
    </main>
    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
