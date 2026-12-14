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

function postedValue($name)
{
    $value = $_POST[$name] ?? '';

    return is_string($value) ? $value : '';
}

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
        'SELECT *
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

    $statement = $pdo->query(
        'SELECT category_id, name
         FROM categories
         ORDER BY name'
    );

    $categories = $statement->fetchAll();
} catch (PDOException $e) {
    error_log('Edit report loading error: ' . $e->getCode());
    http_response_code(500);
    exit('The report could not be loaded. Please try again later.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$name = $report['name'];
$categoryId = (string) ($report['category_id'] ?? '');
$location = $report['location'] ?? '';
$description = $report['description'];

$isFound = $report['report_type'] === 'Found';
$uploadDirectory = dirname(__DIR__) . '/uploads';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(postedValue('name'));
    $categoryId = postedValue('category_id');
    $location = trim(postedValue('location'));
    $description = trim(postedValue('description'));

    if (!hash_equals($_SESSION['csrf_token'], postedValue('csrf_token'))) {
        $errors[] = 'The submission could not be verified. Refresh and try again.';
    }

    if ($name === '' || mb_strlen($name) > 150) {
        $errors[] = 'Item name is required and must be within 150 characters.';
    }

    if (mb_strlen($location) > 255) {
        $errors[] = 'Location must be within 255 characters.';
    }

    if ($isFound && $location === '') {
        $errors[] = 'Enter where the item was found.';
    }

    if ($description === '' || mb_strlen($description) > 5000) {
        $errors[] = 'Description is required and must be within 5,000 characters.';
    }

    $validCategoryIds = array_map(
        'strval',
        array_column($categories, 'category_id')
    );

    if (
        $categoryId !== ''
        && !in_array($categoryId, $validCategoryIds, true)
    ) {
        $errors[] = 'Choose a valid category or leave the category empty.';
    }

    $photo = $_FILES['photo'] ?? null;
    $extension = '';

    if ($photo !== null) {
        if (
            !is_array($photo)
            || !isset($photo['error'])
            || !is_int($photo['error'])
        ) {
            $errors[] = 'The replacement photo upload is invalid.';
        } elseif ($photo['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($photo['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'The photo could not be uploaded. Use a photo under 2 MB.';
            } elseif (
                !isset($photo['tmp_name'])
                || !is_string($photo['tmp_name'])
                || !is_uploaded_file($photo['tmp_name'])
            ) {
                $errors[] = 'The replacement photo upload is invalid.';
            } elseif (
                filesize($photo['tmp_name']) === 0
                || filesize($photo['tmp_name']) > 2 * 1024 * 1024
            ) {
                $errors[] = 'The photo must be a non-empty file under 2 MB.';
            } else {
                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($photo['tmp_name']);
                $imageInfo = @getimagesize($photo['tmp_name']);

                if (
                    !isset($allowedTypes[$mimeType])
                    || $imageInfo === false
                    || $imageInfo['mime'] !== $mimeType
                ) {
                    $errors[] = 'Choose a valid JPEG, PNG, or WebP image.';
                } else {
                    $extension = $allowedTypes[$mimeType];
                }
            }
        }
    }

    if (empty($errors)) {
        $newFilename = '';
        $savedPhoto = '';
        $oldFilename = '';
        $updated = false;

        try {
            if ($extension !== '') {
                if (
                    !is_dir($uploadDirectory)
                    || !is_writable($uploadDirectory)
                ) {
                    throw new RuntimeException(
                        'Upload folder is missing or is not writable.'
                    );
                }

                $newFilename = bin2hex(random_bytes(16)) . '.' . $extension;
                $destination = $uploadDirectory . '/' . $newFilename;

                if (!move_uploaded_file($photo['tmp_name'], $destination)) {
                    throw new RuntimeException('Could not save replacement photo.');
                }

                $savedPhoto = $destination;
            }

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
                throw new RuntimeException('Report is no longer available.');
            }

            $oldFilename = $currentReport['photo_path'];
            $photoPath = $newFilename !== ''
                ? $newFilename
                : $oldFilename;

            $statement = $pdo->prepare(
                'UPDATE items
                 SET name = :name,
                     category_id = :category_id,
                     location = :location,
                     description = :description,
                     photo_path = :photo_path
                 WHERE item_id = :item_id
                   AND reporter_id = :reporter_id'
            );

            $statement->execute([
                'name' => $name,
                'category_id' => $categoryId === '' ? null : $categoryId,
                'location' => $location === '' ? null : $location,
                'description' => $description,
                'photo_path' => $photoPath,
                'item_id' => $itemId,
                'reporter_id' => $_SESSION['user_id']
            ]);

            $pdo->commit();
            $updated = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($savedPhoto !== '' && is_file($savedPhoto)) {
                if (!unlink($savedPhoto)) {
                    error_log('Could not remove an unused replacement photo.');
                }
            }

            error_log('Edit report error: ' . $e->getMessage());
            $errors[] = 'Your changes could not be saved. Please try again.';
        }

        if ($updated) {
            if (
                $newFilename !== ''
                && preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $oldFilename)
            ) {
                $oldPhoto = $uploadDirectory . '/' . $oldFilename;

                if (is_file($oldPhoto) && !unlink($oldPhoto)) {
                    error_log('Could not remove the replaced report photo.');
                }
            }

            $_SESSION['report_message'] = 'Your report was updated successfully.';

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
    <title>Edit Report | Nocturnal</title>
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
        <h1>Edit Report</h1>

        <p>
          <?= escape($report['report_type']) ?>
          report #<?= escape($itemId) ?>
        </p>

        <?php if (!empty($errors)): ?>
          <div role="alert">
            <?php foreach ($errors as $error): ?>
              <p><?= escape($error) ?></p>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form
          method="post"
          action="edit-report.php?id=<?= escape($itemId) ?>"
          enctype="multipart/form-data"
        >
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />

          <label for="name">Item name</label>
          <input
            id="name"
            name="name"
            maxlength="150"
            value="<?= escape($name) ?>"
            required
          />

          <label for="category">Category (optional)</label>
          <select id="category" name="category_id">
            <option value="">Choose a category</option>

            <?php foreach ($categories as $category): ?>
              <option
                value="<?= escape($category['category_id']) ?>"
                <?= $categoryId === (string) $category['category_id']
                    ? 'selected' : '' ?>
              >
                <?= escape($category['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <label for="location">
            <?= $isFound
                ? 'Where it was found'
                : 'Possible location (optional)' ?>
          </label>
          <input
            id="location"
            name="location"
            maxlength="255"
            value="<?= escape($location) ?>"
            <?= $isFound ? 'required' : '' ?>
          />

          <label for="description">Short description</label>
          <textarea
            id="description"
            name="description"
            maxlength="5000"
            required
          ><?= escape($description) ?></textarea>

          <label for="photo">Replacement photo (optional)</label>
          <input
            id="photo"
            name="photo"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            aria-describedby="photo-help"
          />
          <p id="photo-help">
            Leave this empty to keep your current photo.
            JPEG, PNG, or WebP. Maximum 2 MB.
            If the form shows an error, select the replacement photo again.
          </p>

          <button type="submit">Save changes</button>
        </form>

        <p><a href="my-reports.php">Back to My Reports</a></p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>