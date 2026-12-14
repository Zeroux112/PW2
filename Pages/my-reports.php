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

$reports = [];
$error = '';

$message = $_SESSION['report_message'] ?? '';
unset($_SESSION['report_message']);

try {
    $statement = $pdo->prepare(
        'SELECT
            items.item_id,
            items.report_type,
            items.name,
            items.description,
            items.location,
            items.status,
            items.created_at,
            categories.name AS category_name
         FROM items
         LEFT JOIN categories
            ON items.category_id = categories.category_id
         WHERE items.reporter_id = :reporter_id
         ORDER BY items.created_at DESC, items.item_id DESC'
    );

    $statement->execute([
        'reporter_id' => $_SESSION['user_id']
    ]);

    $reports = $statement->fetchAll();
} catch (PDOException $e) {
    error_log('My Reports database error: ' . $e->getCode());
    $error = 'Your reports could not be loaded. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reports | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css">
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
            <a href="profile.php">Profile</a>
        </nav>
    </header>

    <main>
        <section class="box">
            <h1>My Reports</h1>
            <p><a href="summary.php">View and print my activity report</a></p>

            <?php if ($message !== ''): ?>
                <p role="status"><?= escape($message) ?></p>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <p role="alert"><?= escape($error) ?></p>
            <?php elseif (empty($reports)): ?>
                <p>You have not submitted any reports yet.</p>
                <p>
                    <a href="report-lost.php">Report a lost item</a> |
                    <a href="report-found.php">Report a found item</a>
                </p>
            <?php else: ?>

                <?php foreach ($reports as $report): ?>
                    <article class="listing">
                        <h2><?= escape($report['name']) ?></h2>

                        <p>
                            <?= escape($report['report_type']) ?>
                            report #<?= escape($report['item_id']) ?>
                            |
                            <?= escape($report['category_name'] ?? 'Uncategorised') ?>
                        </p>

                        <p>
                            <?= nl2br(escape($report['description'])) ?>
                        </p>

                        <?php if ($report['location'] !== null): ?>
                            <p>
                                <strong>Location:</strong>
                                <?= escape($report['location']) ?>
                            </p>
                        <?php endif; ?>

                        <?php if ($report['status'] !== null): ?>
                            <p>
                                <strong>Status:</strong>
                                <span data-item-status="<?= escape($report['status']) ?>">
                                    <?= escape($report['status']) ?>
                                </span>
                            </p>
                        <?php endif; ?>

                        <p>
                            <strong>Submitted:</strong>
                            <?= escape($report['created_at']) ?>
                        </p>

                        <p>
                            <a href="edit-report.php?id=<?= escape($report['item_id']) ?>">
                                Edit report
                            </a>
                            |
                            <a href="delete-report.php?id=<?= escape($report['item_id']) ?>">
                                Delete report
                            </a>
                        </p>
                    </article>
                <?php endforeach; ?>

            <?php endif; ?>

            <p><a href="profile.php">Back to Profile Settings</a></p>
        </section>
    </main>

    <footer>
        <p class="middle-mark-footer">
            WWW Development Technologies | PW2
        </p>
        <p class="author">
            <a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a>
        </p>
        <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
</body>
</html>
