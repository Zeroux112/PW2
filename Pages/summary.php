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

function escapeSummary($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$error = '';
$summary = [
    'total_reports' => 0,
    'lost_reports' => 0,
    'found_reports' => 0,
    'available_found' => 0,
    'on_hold' => 0,
    'handed_over' => 0
];
$reports = [];

try {
    $statement = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_reports,
            SUM(CASE WHEN report_type = 'Lost' THEN 1 ELSE 0 END) AS lost_reports,
            SUM(CASE WHEN report_type = 'Found' THEN 1 ELSE 0 END) AS found_reports,
            SUM(
                CASE
                    WHEN report_type = 'Found'
                     AND status = 'Available for Claim'
                    THEN 1 ELSE 0
                END
            ) AS available_found,
            SUM(
                CASE
                    WHEN report_type = 'Found'
                     AND status = 'On Hold'
                    THEN 1 ELSE 0
                END
            ) AS on_hold,
            SUM(
                CASE
                    WHEN report_type = 'Found'
                     AND status = 'Securely Handed Over'
                    THEN 1 ELSE 0
                END
            ) AS handed_over
         FROM items
         WHERE reporter_id = :user_id"
    );

    $statement->execute(['user_id' => $_SESSION['user_id']]);
    $summary = $statement->fetch(PDO::FETCH_ASSOC) ?: $summary;

    $statement = $pdo->prepare(
        'SELECT
            items.item_id,
            items.report_type,
            items.name,
            items.status,
            items.created_at,
            categories.name AS category_name
         FROM items
         LEFT JOIN categories
            ON items.category_id = categories.category_id
         WHERE items.reporter_id = :user_id
         ORDER BY items.created_at DESC'
    );

    $statement->execute(['user_id' => $_SESSION['user_id']]);
    $reports = $statement->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Student summary error: ' . $e->getCode());
    $error = 'Your report could not be loaded. Please try again later.';
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>My Activity Report | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header class="no-print">
      <p><a href="student-home.php" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="student-home.php">Home</a>
        <a href="report-lost.php">File for Lost Item</a>
        <a href="report-found.php">File for Found Item</a>
        <a href="items.php">Lost Items</a>
        <a href="claim.php">Claim a Finding</a>
        <a href="profile.php">Profile</a>
      </nav>
    </header>

    <main>
      <section class="box">
        <h1>My Activity Report</h1>
        <p>Generated: <?= escapeSummary(date('d M Y')) ?></p>

        <?php if ($error !== ''): ?>
          <p role="alert"><?= escapeSummary($error) ?></p>
        <?php else: ?>
          <section class="definition" aria-label="Report totals">
            <article class="box">
              <h2>Total reports</h2>
              <p><?= (int) $summary['total_reports'] ?></p>
            </article>
            <article class="box">
              <h2>Lost reports</h2>
              <p><?= (int) $summary['lost_reports'] ?></p>
            </article>
            <article class="box">
              <h2>Found reports</h2>
              <p><?= (int) $summary['found_reports'] ?></p>
            </article>
          </section>

          <h2>Found item status</h2>
          <ul>
            <li>Available for claim: <?= (int) $summary['available_found'] ?></li>
            <li>On hold: <?= (int) $summary['on_hold'] ?></li>
            <li>Handed over: <?= (int) $summary['handed_over'] ?></li>
          </ul>

          <h2>My reports</h2>

          <?php if (empty($reports)): ?>
            <p>You have not filed any items yet.</p>
          <?php else: ?>
            <div class="table-container">
              <table>
                <thead>
                  <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Type</th>
                    <th scope="col">Item</th>
                    <th scope="col">Category</th>
                    <th scope="col">Status</th>
                    <th scope="col">Date filed</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($reports as $report): ?>
                    <tr>
                      <td><?= (int) $report['item_id'] ?></td>
                      <td><?= escapeSummary($report['report_type']) ?></td>
                      <td><?= escapeSummary($report['name']) ?></td>
                      <td>
                        <?= escapeSummary($report['category_name'] ?? 'Other') ?>
                      </td>
                      <td>
                        <?= escapeSummary(
                            $report['status']
                                ?? ($report['report_type'] === 'Lost'
                                    ? 'Still looking'
                                    : 'No status')
                        ) ?>
                      </td>
                      <td>
                        <?= escapeSummary(
                            date('d M Y', strtotime($report['created_at']))
                        ) ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        <?php endif; ?>

        <p class="no-print">
          <button type="button" onclick="window.print()">
            Print / Save as PDF
          </button>
          <a href="my-reports.php">Back to My Reports</a>
        </p>
      </section>
    </main>

    <footer class="no-print">
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
