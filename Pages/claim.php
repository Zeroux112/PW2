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

function postedValue($name)
{
    $value = $_POST[$name] ?? '';

    return is_string($value) ? $value : '';
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$foundItems = [];
$itemId = '';
$proof = '';
$meetingInput = '';
$faceToFace = false;

$success = $_SESSION['claim_success'] ?? '';
unset($_SESSION['claim_success']);

try {
    $statement = $pdo->prepare(
        "SELECT items.item_id, items.name, categories.name AS category_name
         FROM items
         LEFT JOIN categories
            ON items.category_id = categories.category_id
         WHERE items.report_type = 'Found'
           AND items.status = 'Available for Claim'
           AND items.reporter_id <> :user_id
         ORDER BY items.created_at DESC"
    );

    $statement->execute([
        'user_id' => $_SESSION['user_id']
    ]);

    $foundItems = $statement->fetchAll();
} catch (PDOException $e) {
    error_log('Claim item loading error: ' . $e->getCode());
    $errors[] = 'Available items could not be loaded. Try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $itemId = postedValue('item_id');
    $proof = trim(postedValue('proof'));
    $meetingInput = postedValue('proposed_meeting_time');
    $faceToFace = postedValue('face_to_face') === '1';

    if (!hash_equals($_SESSION['csrf_token'], postedValue('csrf_token'))) {
        $errors[] = 'The submission could not be verified. Refresh and try again.';
    }

    if (!ctype_digit($itemId) || (int) $itemId < 1) {
        $errors[] = 'Choose a valid found item.';
    }

    if ($proof === '' || mb_strlen($proof) > 5000) {
        $errors[] = 'Proof of ownership is required and must be under 5,000 characters.';
    }

    $meetingDate = DateTime::createFromFormat('Y-m-d\TH:i', $meetingInput);

    if (
        !$meetingDate
        || $meetingDate->format('Y-m-d\TH:i') !== $meetingInput
    ) {
        $errors[] = 'Choose a valid proposed meeting time.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                "SELECT item_id, reporter_id, name
                 FROM items
                 WHERE item_id = :item_id
                   AND report_type = 'Found'
                   AND status = 'Available for Claim'
                   AND reporter_id <> :claimant_id
                 FOR UPDATE"
            );

            $statement->execute([
                'item_id' => (int) $itemId,
                'claimant_id' => $_SESSION['user_id']
            ]);

            $foundItem = $statement->fetch();

            if (!$foundItem) {
                throw new RuntimeException(
                    'That item is no longer available to claim.'
                );
            }

            $statement = $pdo->prepare(
                'INSERT INTO claims
                    (item_id, claimant_id, proof, face_to_face, proposed_meeting_time)
                 VALUES
                    (:item_id, :claimant_id, :proof, :face_to_face, :meeting_time)'
            );

            $statement->execute([
                'item_id' => (int) $itemId,
                'claimant_id' => $_SESSION['user_id'],
                'proof' => $proof,
                'face_to_face' => $faceToFace ? 1 : 0,
                'meeting_time' => $meetingDate->format('Y-m-d H:i:s')
            ]);

            $claimId = (int) $pdo->lastInsertId();

            $statement = $pdo->prepare(
                'INSERT INTO notifications (recipient_id, claim_id, message)
                 VALUES (:recipient_id, :claim_id, :message)'
            );

            $statement->execute([
                'recipient_id' => $foundItem['reporter_id'],
                'claim_id' => $claimId,
                'message' => ($_SESSION['name'] ?? 'A student')
                    . ' submitted a claim for "' . $foundItem['name'] . '".'
            ]);

            $pdo->commit();

            $_SESSION['claim_success'] = 'Your claim was submitted successfully.';
            header('Location: claim.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Claim submission error: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Your claim could not be submitted. Please try again.';
        }
    }
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Claim a Finding | Nocturnal</title>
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
        <a href="claim.php" aria-current="page">Claim a Finding</a>
        <a href="profile.php">Profile</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>Claim a Finding</h1>

        <?php if ($success !== ''): ?>
          <p role="status"><?= escape($success) ?></p>
        <?php endif; ?>

        <?php foreach ($errors as $error): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php endforeach; ?>

        <?php if (empty($foundItems)): ?>
          <p>There are no found items available to claim right now.</p>
        <?php else: ?>
          <form method="post" action="claim.php">
            <input
              type="hidden"
              name="csrf_token"
              value="<?= escape($_SESSION['csrf_token']) ?>"
            />

            <label for="item">Found item</label>
            <select id="item" name="item_id" required>
              <option value="">Choose an item</option>
              <?php foreach ($foundItems as $item): ?>
                <option
                  value="<?= (int) $item['item_id'] ?>"
                  <?= $itemId === (string) $item['item_id'] ? 'selected' : '' ?>
                >
                  #<?= (int) $item['item_id'] ?>
                  <?= escape($item['name']) ?>
                  | <?= escape($item['category_name'] ?? 'Other') ?>
                </option>
              <?php endforeach; ?>
            </select>

            <label for="proof">Proof of ownership</label>
            <textarea
              id="proof"
              name="proof"
              maxlength="5000"
              required
            ><?= escape($proof) ?></textarea>

            <label>
              <input
                type="checkbox"
                name="face_to_face"
                value="1"
                <?= $faceToFace ? 'checked' : '' ?>
              />
              Prefer to say face to face
            </label>

            <label for="time">Proposed meeting time</label>
            <input
              type="datetime-local"
              id="time"
              name="proposed_meeting_time"
              value="<?= escape($meetingInput) ?>"
              required
            />

            <button type="submit">Submit claim</button>
          </form>
        <?php endif; ?>

        <p><a href="notifications.php">Preview notifications</a></p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>