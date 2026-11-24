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
  </head>
  <body>
    <header>
      <p><a href="student-home.php" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="student-home.php" aria-current="page">Home</a>
        <a href="report-lost.html">File for Lost Item</a>
        <a href="report-found.html">File for Found Item</a>
        <a href="items.html">Lost Items</a>
        <a href="claim.html">Claim a Finding</a>
        <a href="profile.php">Profile Settings</a>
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
            <a href="report-lost.html">Report a lost item</a> |
            <a href="items.html">Browse items</a>
          </p>
        </div>
      </section>
      <section class="definition">
        <article class="box">
          <h2 class="lost-title">Your reports</h2>
          <p><a href="my-reports.html">View and manage your listings</a></p>
        </article>
        <article class="box">
          <h2 class="found-title">Notifications</h2>
          <p>
            <a href="notifications.html">Check claims and pickup updates</a>
          </p>
        </article>
      </section>
    </main>
    <footer>
      <h4 class="author">Md Nafis Bin Siddiquei and Robin Kuri | 2026</h4>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
    </footer>
  </body>
</html>
