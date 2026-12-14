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

$error = $_SESSION['notification_error'] ?? '';
$success = $_SESSION['notification_success'] ?? '';
unset($_SESSION['notification_error'], $_SESSION['notification_success']);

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
            notifications.claim_id,
            notifications.message,
            notifications.created_at,
            notifications.read_at,
            claims.status AS claim_status,
            claims.proposed_meeting_time,
            claims.pickup_location,
            items.name AS item_name,
            items.reporter_id AS item_owner_id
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
                <p>Claim status: <?= escape($notification['claim_status']) ?></p>

                <?php if ($notification['proposed_meeting_time'] !== null): ?>
                  <p>
                    Proposed time:
                    <?= escape($notification['proposed_meeting_time']) ?>
                  </p>
                <?php endif; ?>

                <?php if ($notification['pickup_location'] !== null): ?>
                  <p>
                    Proposed place:
                    <?= escape($notification['pickup_location']) ?>
                  </p>
                <?php endif; ?>
              <?php endif; ?>

              <p>Received: <?= escape($notification['created_at']) ?></p>

              <?php if (
                  $notification['claim_status'] === 'Pending'
                  && (int) $notification['item_owner_id'] === (int) $_SESSION['user_id']
              ): ?>
                <form method="post" action="claim-response.php">
                  <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escape($_SESSION['csrf_token']) ?>"
                  />
                  <input
                    type="hidden"
                    name="claim_id"
                    value="<?= (int) $notification['claim_id'] ?>"
                  />
                  <input type="hidden" name="action" value="approve" />
                  <button type="submit">Approve claim</button>
                </form>

                <form method="post" action="claim-response.php">
                  <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escape($_SESSION['csrf_token']) ?>"
                  />
                  <input
                    type="hidden"
                    name="claim_id"
                    value="<?= (int) $notification['claim_id'] ?>"
                  />
                  <input type="hidden" name="action" value="deny" />

                  <label for="reason-<?= (int) $notification['claim_id'] ?>">
                    Reason for declining
                  </label>
                  <select
                    id="reason-<?= (int) $notification['claim_id'] ?>"
                    name="reason"
                    required
                  >
                    <option value="">Choose a reason</option>
                    <option value="place">I cannot meet at the proposed place</option>
                    <option value="time">I cannot meet at the proposed time</option>
                    <option value="both">I cannot meet at either the proposed time or place</option>
                  </select>

                  <button type="submit">Decline claim</button>
                </form>
              <?php endif; ?>

              <?php if (
                  $notification['claim_status'] === 'Pickup Confirmed'
                  && (int) $notification['item_owner_id'] === (int) $_SESSION['user_id']
              ): ?>
                <form method="post" action="claim-response.php">
                  <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escape($_SESSION['csrf_token']) ?>"
                  />
                  <input
                    type="hidden"
                    name="claim_id"
                    value="<?= (int) $notification['claim_id'] ?>"
                  />
                  <input type="hidden" name="action" value="complete" />
                  <button type="submit">Mark pickup as completed</button>
                </form>
              <?php endif; ?>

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
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
