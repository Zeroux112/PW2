<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'use_strict_mode' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
    ]);
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../Includes/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* Save the layout preference in a cookie. */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'save_view'
) {
    $token = $_POST['csrf_token'] ?? '';
    $newView = $_POST['view'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(400);
        exit('The request could not be verified. Refresh and try again.');
    }

    if (!is_string($newView) || !in_array($newView, ['cards', 'list'], true)) {
        http_response_code(400);
        exit('Choose a valid display option.');
    }

    setcookie('items_view', $newView, [
        'expires' => time() + (30 * 24 * 60 * 60),
        'path' => '/PW2',
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    /* Keep the current filters when the page reloads. */
    $redirectFilters = [];

    $filterType = $_POST['filter_type'] ?? '';
    if (is_string($filterType) && in_array($filterType, ['Lost', 'Found'], true)) {
        $redirectFilters['type'] = $filterType;
    }

    $filterName = $_POST['filter_name'] ?? '';
    if (is_string($filterName) && trim($filterName) !== '') {
        $redirectFilters['name'] = trim($filterName);
    }

    $filterCategory = $_POST['filter_category'] ?? '';
    if (
        is_string($filterCategory)
        && ctype_digit($filterCategory)
        && (int) $filterCategory > 0
    ) {
        $redirectFilters['category'] = $filterCategory;
    }

    $redirect = 'items.php';
    if (!empty($redirectFilters)) {
        $redirect .= '?' . http_build_query($redirectFilters);
    }

    header('Location: ' . $redirect);
    exit;
}

$type = $_GET['type'] ?? '';
$name = trim(is_string($_GET['name'] ?? null) ? $_GET['name'] : '');
$categoryId = (int) ($_GET['category'] ?? 0);

$view = $_COOKIE['items_view'] ?? 'cards';
if (!in_array($view, ['cards', 'list'], true)) {
    $view = 'cards';
}

$categoryStatement = $pdo->query(
    "SELECT category_id, name FROM categories ORDER BY name"
);
$categories = $categoryStatement->fetchAll(PDO::FETCH_ASSOC);

$sql = "SELECT items.*, categories.name AS category_name,
               users.name AS owner_name,
               users.email AS owner_email,
               users.phone AS owner_phone
        FROM items
        LEFT JOIN categories
        ON items.category_id = categories.category_id
        LEFT JOIN users
        ON items.reporter_id = users.user_id
           AND items.report_type = 'Lost'";

$conditions = [];
$values = [];

if ($type === 'Lost' || $type === 'Found') {
    $conditions[] = "items.report_type = :type";
    $values['type'] = $type;
}

if ($name !== '') {
    $conditions[] = "items.name LIKE :name";
    $values['name'] = '%' . $name . '%';
}

if ($categoryId > 0) {
    $conditions[] = "items.category_id = :category";
    $values['category'] = $categoryId;
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY items.created_at DESC";

$itemStatement = $pdo->prepare($sql);
$itemStatement->execute($values);
$items = $itemStatement->fetchAll(PDO::FETCH_ASSOC);

function escapeHtml($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Lost Items | Nocturnal</title>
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
        <a href="items.php" aria-current="page">Lost Items</a>
        <a href="claim.php">Claim a Finding</a>
        <a href="profile.php">Profile</a>
      </nav>
    </header>

    <main>
      <section class="box">
        <h1>Browse Items</h1>
        <form class="filters no-print" method="post" action="items.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
          />
          <input type="hidden" name="action" value="save_view" />

          <input
            type="hidden"
            name="filter_type"
            value="<?= escapeHtml($type) ?>"
          />
          <input
            type="hidden"
            name="filter_name"
            value="<?= escapeHtml($name) ?>"
          />
          <input
            type="hidden"
            name="filter_category"
            value="<?= (int) $categoryId ?>"
          />

          <label for="items-view">Display items as</label>
          <select id="items-view" name="view">
            <option value="cards" <?= $view === 'cards' ? 'selected' : '' ?>>
              Cards
            </option>
            <option value="list" <?= $view === 'list' ? 'selected' : '' ?>>
              List
            </option>
          </select>

          <button type="submit">Save display preference</button>
        </form>

        <p class="no-print">
          Your display preference is saved in a cookie for 30 days.
        </p>

        <form class="filters" method="get" action="items.php">
          <label for="type">Show</label>
          <select id="type" name="type">
            <option value="">All</option>
            <option value="Lost" <?= $type === 'Lost' ? 'selected' : '' ?>>Lost</option>
            <option value="Found" <?= $type === 'Found' ? 'selected' : '' ?>>Found</option>
          </select>

          <label for="name">Name</label>
          <input
            type="search"
            id="name"
            name="name"
            value="<?= escapeHtml($name) ?>"
          />

          <label for="category">Category</label>
          <select id="category" name="category">
            <option value="">All categories</option>
            <?php foreach ($categories as $category): ?>
              <option
                value="<?= (int)$category['category_id'] ?>"
                <?= $categoryId === (int)$category['category_id'] ? 'selected' : '' ?>
              >
                <?= escapeHtml($category['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <button type="submit">Filter</button>
        </form>

        <div class="gallery-grid <?= $view === 'list' ? 'list-view' : 'card-view' ?>">
          <?php if (empty($items)): ?>
            <p>No items matched your search.</p>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <article class="listing">
                <?php if (!empty($item['photo_path'])): ?>
                  <img
                    src="../uploads/<?= rawurlencode(basename((string)$item['photo_path'])) ?>"
                    alt="<?= escapeHtml($item['name']) ?>"
                  />
                <?php endif; ?>

                <h2><?= escapeHtml($item['name']) ?></h2>
                <p>
                  <?= escapeHtml($item['report_type']) ?>
                  |
                  <?= escapeHtml($item['category_name'] ?? 'Other') ?>
                </p>
                <p data-item-status="<?= escapeHtml($item['status']) ?>">
                  <?= escapeHtml($item['status']) ?>
                </p>
                <p><?= escapeHtml($item['description']) ?></p>

                <?php if (!empty($item['location'])): ?>
                  <p>Location: <?= escapeHtml($item['location']) ?></p>
                <?php endif; ?>

                <p>
                  Posted:
                  <?= escapeHtml(date('d M Y', strtotime($item['created_at']))) ?>
                </p>

                <?php if ($item['report_type'] === 'Lost'): ?>
                  <details>
                    <summary>View owner details</summary>
                    <p>Name: <?= escapeHtml($item['owner_name']) ?></p>
                    <p>Email: <?= escapeHtml($item['owner_email']) ?></p>
                    <p>Phone: <?= escapeHtml($item['owner_phone']) ?></p>
                  </details>
                <?php endif; ?>

                <?php if (
                    $item['report_type'] === 'Found'
                    && $item['status'] === 'Available for Claim'
                ): ?>
                  <p><a href="claim.php">Claim this finding</a></p>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
