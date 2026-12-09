<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../Includes/db.php';

$type = $_GET['type'] ?? '';
$name = trim($_GET['name'] ?? '');
$categoryId = (int)($_GET['category'] ?? 0);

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

        <div class="gallery-grid">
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
      <h4 class="author">Md Nafis Bin Siddiquei and Robin Kuri | 2026</h4>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
    </footer>
  </body>
</html>
