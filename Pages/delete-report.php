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

$itemId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$itemId) {
    http_response_code(400);
    exit('Invalid report ID. Return to My Reports and select a report.');
}

try {
    $statement = $pdo->prepare(
        'SELECT item_id, name, report_type
         FROM items
         WHERE item_id = :item_id
           AND reporter_id = :reporter_id'
    );

    $statement->execute([
        'item_id' => $itemId,
        'reporter_id' => $_SESSION['user_id']
    ]);

    $report = $statement->fetch();

    if (!$report) {
        http_response_code(404);
        exit('Report not found or unavailable to your account.');
    }
} catch (PDOException $e) {
    error_log('Delete report loading error: ' . $e->getCode());
    http_response_code(500);
    exit('The report could not be loaded. Please try again later.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$uploadDirectory = dirname(__DIR__) . '/uploads';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $confirmation = $_POST['confirm_delete'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'The submission could not be verified. Refresh and try again.';
    } elseif ($confirmation !== '1') {
        $error = 'Please confirm that you want to delete this report.';
    } else {
        $deleted = false;
        $filename = '';

        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'SELECT photo_path
                 FROM items
                 WHERE item_id = :item_id
                   AND reporter_id = :reporter_id
                 FOR UPDATE'
            );

            $statement->execute([
                'item_id' => $itemId,
                'reporter_id' => $_SESSION['user_id']
            ]);

            $currentReport = $statement->fetch();

            if (!$currentReport) {
                $pdo->rollBack();

                $_SESSION['report_message'] =
                    'That report is no longer available.';

                header('Location: my-reports.php');
                exit;
            }

            $filename = $currentReport['photo_path'];

            $statement = $pdo->prepare(
                'DELETE FROM items
                 WHERE item_id = :item_id
                   AND reporter_id = :reporter_id'
            );

            $statement->execute([
                'item_id' => $itemId,
                'reporter_id' => $_SESSION['user_id']
            ]);

            $pdo->commit();
            $deleted = true;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ((int) ($e->errorInfo[1] ?? 0) === 1451) {
                $error = 'This report has claim history and cannot be deleted.';
            } else {
                error_log('Delete report database error: ' . $e->getCode());
                $error = 'The report could not be deleted. Please try again.';
            }
        }

        if ($deleted) {
            $message = 'Your report was deleted successfully.';

            if (preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $filename)) {
                $photoPath = $uploadDirectory . '/' . $filename;

                if (is_file($photoPath) && !unlink($photoPath)) {
                    error_log('Could not remove the deleted report photo.');
                    $message .= ' Its photo could not be removed from storage.';
                }
            }

            $_SESSION['report_message'] = $message;

            header('Location: my-reports.php');
            exit;
        }
    }
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Delete Report | Nocturnal</title>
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
        <a href="profile.php">Profile</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>Delete Report</h1>

        <?php if ($error !== ''): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php endif; ?>

        <p>
          Delete your <?= escape($report['report_type']) ?> report
          for <?= escape($report['name']) ?>
          (#<?= escape($report['item_id']) ?>)?
        </p>

        <p>This permanently removes the report and its photo.</p>

        <form
          method="post"
          action="delete-report.php?id=<?= escape($itemId) ?>"
        >
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />

          <button type="submit" name="confirm_delete" value="1">
            Confirm deletion
          </button>
        </form>

        <p>
          <a href="my-reports.php">Cancel and return to My Reports</a>
        </p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>