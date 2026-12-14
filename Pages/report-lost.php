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
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$categories = [];
$name = '';
$categoryId = '';
$location = '';
$description = '';

$success = $_SESSION['report_success'] ?? '';
unset($_SESSION['report_success']);

$uploadDirectory = dirname(__DIR__) . '/uploads';

try {
    $statement = $pdo->query(
        'SELECT category_id, name
         FROM categories
         ORDER BY name'
    );

    $categories = $statement->fetchAll();
} catch (PDOException $e) {
    error_log('Category loading error: ' . $e->getCode());
    $errors[] = 'The form could not load its categories. Try again later.';
}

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

    if ($location === '' || mb_strlen($location) > 255) {
        $errors[] = 'Possible location is required and must be within 255 characters.';
    }

    if ($description === '' || mb_strlen($description) > 5000) {
        $errors[] = 'Description is required and must be within 5,000 characters.';
    }

    $validCategoryIds = array_map(
        'strval',
        array_column($categories, 'category_id')
    );

    if (!in_array($categoryId, $validCategoryIds, true)) {
        $errors[] = 'Choose a valid category.';
    }

    $photo = $_FILES['photo'] ?? null;
    $extension = '';

    if ($photo !== null && ($photo['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
        if (
            !is_array($photo)
            || !isset($photo['error'])
            || !is_int($photo['error'])
        ) {
            $errors[] = 'The photo upload is invalid.';
        } elseif ($photo['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The photo could not be uploaded. Select a photo under 2 MB.';
        } elseif (
            !isset($photo['tmp_name'])
            || !is_string($photo['tmp_name'])
            || !is_uploaded_file($photo['tmp_name'])
        ) {
            $errors[] = 'The photo upload is invalid.';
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

    if (empty($errors)) {
        $filename = '';
        $savedPhoto = '';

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

                $filename = bin2hex(random_bytes(16)) . '.' . $extension;
                $destination = $uploadDirectory . '/' . $filename;

                if (!move_uploaded_file($photo['tmp_name'], $destination)) {
                    throw new RuntimeException('Could not save the uploaded photo.');
                }

                $savedPhoto = $destination;
            }

            $statement = $pdo->prepare(
                "INSERT INTO items
                    (
                        reporter_id,
                        category_id,
                        report_type,
                        name,
                        description,
                        location,
                        photo_path,
                        status
                    )
                 VALUES
                    (
                        :reporter_id,
                        :category_id,
                        'Lost',
                        :name,
                        :description,
                        :location,
                        :photo_path,
                        NULL
                    )"
            );

            $statement->execute([
                'reporter_id' => $_SESSION['user_id'],
                'category_id' => $categoryId,
                'name' => $name,
                'description' => $description,
                'location' => $location,
                'photo_path' => $filename
            ]);

            $_SESSION['report_success'] =
                'Your Lost report was saved successfully.';

            header('Location: report-lost.php');
            exit;
        } catch (Throwable $e) {
            if ($savedPhoto !== '' && is_file($savedPhoto)) {
                if (!unlink($savedPhoto)) {
                    error_log('Could not remove photo after a failed report.');
                }
            }

            error_log('Lost report error: ' . $e->getMessage());
            $errors[] = 'Your report could not be saved. Please try again.';
        }
    }
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>File for Lost Item | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header>
      <p><a href="student-home.php" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="student-home.php">Home</a>
        <a href="report-lost.php" aria-current="page">File for Lost Item</a>
        <a href="report-found.php">File for Found Item</a>
        <a href="items.php">Lost Items</a>
        <a href="claim.php">Claim a Finding</a>
        <a href="profile.php">Profile</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>File for Lost Item</h1>

        <?php if ($success !== ''): ?>
          <p role="status"><?= escape($success) ?></p>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div role="alert">
            <?php foreach ($errors as $error): ?>
              <p><?= escape($error) ?></p>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form
          method="post"
          action="report-lost.php"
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

          <label for="category">Category</label>
          <select id="category" name="category_id" required>
            <option value="">Choose a category</option>

            <?php foreach ($categories as $category): ?>
              <option
                value="<?= escape((string) $category['category_id']) ?>"
                <?= $categoryId === (string) $category['category_id']
                    ? 'selected' : '' ?>
              >
                <?= escape($category['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <label for="location">Possible location</label>
          <input
            id="location"
            name="location"
            maxlength="255"
            value="<?= escape($location) ?>"
            required
          />

          <label for="description">Short description</label>
          <textarea
            id="description"
            name="description"
            maxlength="5000"
            required
          ><?= escape($description) ?></textarea>

          <label for="photo">Item photo (optional)</label>
          <input
            id="photo"
            name="photo"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            aria-describedby="photo-help"
          />
          <p id="photo-help">
            JPEG, PNG, or WebP. Maximum 2 MB.
            If you selected a photo and the form shows an error, select it again.
          </p>

          <button type="submit">Submit report</button>
        </form>

        <p><a href="matches.html">Preview possible matches</a></p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>