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
$success = $_SESSION['notification_success'] ?? '';
unset($_SESSION['notification_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $notificationId = filter_input(
        INPUT_POST,
        'notification_id',
        FILTER_VALIDATE_INT
    );

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'The request could not be verified. Refresh and try again.';
    } elseif (!$notificationId || $notificationId < 1) {
        $error = 'Invalid notification.';
    } else {
        try {
            $statement = $pdo->prepare(
                'UPDATE notifications
                 SET read_at = CURRENT_TIMESTAMP
                 WHERE notification_id = :notification_id
                   AND recipient_id = :recipient_id
                   AND read_at IS NULL'
            );

            $statement->execute([
                'notification_id' => $notificationId,
                'recipient_id' => $_SESSION['user_id']
            ]);

            $_SESSION['notification_success'] = 'Notification marked as read.';
            header('Location: notifications.php');
            exit;
        } catch (PDOException $e) {
            error_log('Notification update error: ' . $e->getCode());
            $error = 'The notification could not be updated.';
        }
    }
}

try {
    $statement = $pdo->prepare(
        'SELECT
            notifications.notification_id,
            notifications.message,
            notifications.created_at,
            notifications.read_at,
            items.name AS item_name
         FROM notifications
         LEFT JOIN claims
            ON notifications.claim_id = claims.claim_id
         LEFT JOIN items
            ON claims.item_id = items.item_id
         WHERE notifications.recipient_id = :recipient_id
         ORDER BY notifications.created_at DESC,
                  notifications.notification_id DESC'
    );

    $statement->execute([
        'recipient_id' => $_SESSION['user_id']
    ]);

    $notifications = $statement->fetchAll();
} catch (PDOException $e) {
    error_log('Notification loading error: ' . $e->getCode());
    $notifications = [];
    $error = 'Notifications could not be loaded. Try again later.';
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Notifications | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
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
        <a href="profile.php">Profile Settings</a>
      </nav>
    </header>

    <main>
      <section class="box">
        <h1>Notifications</h1>

        <?php if ($success !== ''): ?>
          <p role="status"><?= escape($success) ?></p>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php endif; ?>

        <?php if (empty($notifications)): ?>
          <p>You have no notifications.</p>
        <?php else: ?>
          <?php foreach ($notifications as $notification): ?>
            <article class="listing">
              <p>
                <strong>
                  <?= $notification['read_at'] === null ? 'Unread' : 'Read' ?>
                </strong>
              </p>

              <p><?= escape($notification['message']) ?></p>

              <?php if ($notification['item_name'] !== null): ?>
                <p>Item: <?= escape($notification['item_name']) ?></p>
              <?php endif; ?>

              <p>Received: <?= escape($notification['created_at']) ?></p>

              <?php if ($notification['read_at'] === null): ?>
                <form method="post" action="notifications.php">
                  <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escape($_SESSION['csrf_token']) ?>"
                  />
                  <input
                    type="hidden"
                    name="notification_id"
                    value="<?= (int) $notification['notification_id'] ?>"
                  />
                  <button type="submit">Mark as read</button>
                </form>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>
    </main>

    <footer>
      <h4 class="author">Md Nafis Bin Siddiquei and Robin Kuri | 2026</h4>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
    </footer>
  </body>
</html>
