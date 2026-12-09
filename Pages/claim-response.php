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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$token = $_POST['csrf_token'] ?? '';
$claimId = filter_input(INPUT_POST, 'claim_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
$reason = $_POST['reason'] ?? '';

$reasons = [
    'place' => 'The finder cannot meet at the proposed place.',
    'time' => 'The finder cannot meet at the proposed time.',
    'both' => 'The finder cannot meet at the proposed time or place.'
];

if (
    !is_string($token)
    || !hash_equals($_SESSION['csrf_token'], $token)
    || !$claimId
    || !is_string($action)
    || !in_array($action, ['approve', 'deny', 'complete'], true)
    || ($action === 'deny'
        && (!is_string($reason) || !isset($reasons[$reason])))
) {
    $_SESSION['notification_error'] =
        'The response could not be verified. Please try again.';
    header('Location: notifications.php');
    exit;
}

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'SELECT
            claims.claim_id,
            claims.claimant_id,
            claims.item_id,
            claims.status AS claim_status,
            items.name AS item_name,
            items.status AS item_status
         FROM claims
         JOIN items ON claims.item_id = items.item_id
         WHERE claims.claim_id = :claim_id
           AND items.reporter_id = :reporter_id
         FOR UPDATE'
    );

    $statement->execute([
        'claim_id' => $claimId,
        'reporter_id' => $_SESSION['user_id']
    ]);

    $claim = $statement->fetch();

    if (!$claim) {
        throw new RuntimeException(
            'This claim does not belong to one of your found items.'
        );
    }

    if (
        in_array($action, ['approve', 'deny'], true)
        && (
            $claim['claim_status'] !== 'Pending'
            || $claim['item_status'] !== 'Available for Claim'
        )
    ) {
        throw new RuntimeException(
            'This claim is no longer waiting for a response.'
        );
    }

    if (
        $action === 'complete'
        && (
            $claim['claim_status'] !== 'Pickup Confirmed'
            || $claim['item_status'] !== 'On Hold'
        )
    ) {
        throw new RuntimeException(
            'Only an approved pickup can be marked as completed.'
        );
    }

    if ($action === 'approve') {
        $newClaimStatus = 'Pickup Confirmed';
        $newItemStatus = 'On Hold';
        $message = 'Your claim for "' . $claim['item_name']
            . '" was approved by the finder.';
    } elseif ($action === 'deny') {
        $newClaimStatus = 'Declined';
        $newItemStatus = null;
        $message = 'Your claim for "' . $claim['item_name']
            . '" was declined. Reason: ' . $reasons[$reason];
    } else {
        $newClaimStatus = 'Completed';
        $newItemStatus = 'Securely Handed Over';
        $message = 'Pickup for "' . $claim['item_name']
            . '" was marked as completed by the finder.';
    }

    $statement = $pdo->prepare(
        'UPDATE claims
         SET status = :new_status
         WHERE claim_id = :claim_id
           AND status = :old_status'
    );

    $statement->execute([
        'new_status' => $newClaimStatus,
        'claim_id' => $claimId,
        'old_status' => $claim['claim_status']
    ]);

    if ($statement->rowCount() !== 1) {
        throw new RuntimeException(
            'The claim was already updated. Refresh and check its status.'
        );
    }

    if ($newItemStatus !== null) {
        $statement = $pdo->prepare(
            'UPDATE items
             SET status = :new_status
             WHERE item_id = :item_id
               AND reporter_id = :reporter_id
               AND report_type = "Found"
               AND status = :old_status'
        );

        $statement->execute([
            'new_status' => $newItemStatus,
            'item_id' => $claim['item_id'],
            'reporter_id' => $_SESSION['user_id'],
            'old_status' => $claim['item_status']
        ]);

        if ($statement->rowCount() !== 1) {
            throw new RuntimeException(
                'The item status could not be updated.'
            );
        }
    }

    $statement = $pdo->prepare(
        'INSERT INTO notifications (recipient_id, claim_id, message)
         VALUES (:recipient_id, :claim_id, :message)'
    );

    $statement->execute([
        'recipient_id' => $claim['claimant_id'],
        'claim_id' => $claimId,
        'message' => $message
    ]);

    $statement = $pdo->prepare(
        'UPDATE notifications
         SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
         WHERE claim_id = :claim_id
           AND recipient_id = :recipient_id'
    );

    $statement->execute([
        'claim_id' => $claimId,
        'recipient_id' => $_SESSION['user_id']
    ]);

    $pdo->commit();

    $_SESSION['notification_success'] =
        $action === 'approve'
            ? 'The claim was approved.'
            : ($action === 'deny'
                ? 'The claim was declined and the reason was sent.'
                : 'The pickup was marked as completed.');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Claim response error: ' . $e->getMessage());

    $_SESSION['notification_error'] =
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'The response could not be saved. Please try again.';
}

header('Location: notifications.php');
exit;
