<?php

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off'
]);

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
$studentId = '';
$name = '';
$phone = '';
$email = '';

$success = $_SESSION['signup_success'] ?? '';
unset($_SESSION['signup_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = trim(postedValue('student_id'));
    $name = trim(postedValue('name'));
    $phone = trim(postedValue('phone'));
    $email = trim(postedValue('email'));
    $password = postedValue('password');

    if (!hash_equals($_SESSION['csrf_token'], postedValue('csrf_token'))) {
        $errors[] = 'Your form could not be verified. Refresh and try again.';
    }

    if ($studentId === '' || mb_strlen($studentId) > 50) {
        $errors[] = 'Student ID is required and must be within 50 characters.';
    }

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Name is required and must be within 100 characters.';
    }

    if ($phone === '' || mb_strlen($phone) > 30) {
        $errors[] = 'Phone number is required and must be within 30 characters.';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || mb_strlen($email) > 254
    ) {
        $errors[] = 'Enter a valid email address within 254 characters.';
    }

    if (
        mb_strlen($password) < 8
        || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[0-9]/', $password)
        || !preg_match('/[\p{P}\p{S}]/u', $password)
    ) {
        $errors[] = 'Password must have at least 8 characters, '
            . 'one uppercase letter, one number, and one symbol.';
    }

    if (strlen($password) > 72 || strpos($password, "\0") !== false) {
        $errors[] = 'Password must be within 72 bytes and contain no null bytes.';
    }

    if (empty($errors)) {
        try {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $statement = $pdo->prepare(
                "INSERT INTO users
                    (student_id, name, phone, email, password_hash, role)
                 VALUES
                    (:student_id, :name, :phone, :email, :password_hash, 'student')"
            );

            $statement->execute([
                'student_id' => $studentId,
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'password_hash' => $passwordHash
            ]);

            $_SESSION['signup_success'] =
                'Account created successfully. You can now go to Student Login.';

            header('Location: signup.php');
            exit;
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'That student ID or email address is already registered.';
            } else {
                error_log('Registration database error: ' . $e->getCode());
                $errors[] = 'Registration could not be completed. Try again later.';
            }
        }
    }
}
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Sign Up | Nocturnal</title>
    <link rel="stylesheet" href="../Styles/styles.css" />
    <script defer src="../Scripts/navigation.js"></script>
  </head>
  <body>
    <header>
      <p><a href="../index.html" class="title">Nocturnal</a></p>
      <nav aria-label="Main navigation">
        <a href="../index.html">Home</a>
        <a href="login.php">Student Login</a>
        <a href="signup.php" aria-current="page">Sign Up</a>
      </nav>
    </header>

    <main>
      <section class="box form-section">
        <h1>Student Sign Up</h1>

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

        <form method="post" action="signup.php">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
          />

          <label for="student-id">University student ID</label>
          <input
            id="student-id"
            name="student_id"
            maxlength="50"
            value="<?= escape($studentId) ?>"
            required
          />

          <label for="name">Name</label>
          <input
            id="name"
            name="name"
            autocomplete="name"
            maxlength="100"
            value="<?= escape($name) ?>"
            required
          />

          <label for="phone">Phone number</label>
          <input
            id="phone"
            name="phone"
            type="tel"
            autocomplete="tel"
            maxlength="30"
            value="<?= escape($phone) ?>"
            required
          />

          <label for="email">Email address</label>
          <input
            id="email"
            name="email"
            type="email"
            autocomplete="email"
            maxlength="254"
            value="<?= escape($email) ?>"
            required
          />

          <label for="password">Password</label>
          <input
            id="password"
            name="password"
            type="password"
            minlength="8"
            autocomplete="new-password"
            aria-describedby="rules"
            required
          />

          <p id="rules">
            At least 8 characters, one uppercase letter, one number,
            and one symbol. Maximum 72 bytes.
          </p>

          <button type="submit">Create account</button>
        </form>

        <p><a href="login.php">Go to Student Login</a></p>
      </section>
    </main>

    <footer>
      <p class="middle-mark-footer">WWW Development Technologies | PW2</p>
      <p class="author"><a href="mailto:nafis.siddiquei@knf.stud.vu.lt">Md Nafis Bin Siddiquei</a> || <a href="mailto:robin.kuri@knf.stud.vu.lt">Robin Kuri</a></p>
      <p class="footer-copyright">&copy; 2026 All rights reserved.</p>
    </footer>
  </body>
</html>
