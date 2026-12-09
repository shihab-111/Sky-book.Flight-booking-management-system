<?php
// register.php — Customer Account Registration (must register before signing in to book seats)
require_once __DIR__ . '/config/db.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$redirect = safe_redirect($_GET['redirect'] ?? $_POST['redirect'] ?? '', '');
$error    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name  = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || strlen($pass) < 6) {
        $error = 'Please enter a valid name, email, phone, and password (at least 6 characters).';
    } elseif ($email === 'admin@skybook.com') {
        $error = 'This email is reserved for the fixed administrator account.';
    } else {
        try {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
              INSERT INTO User (full_name, email, password_hash, phone, role)
              VALUES (?, ?, ?, ?, 'customer')
            ");
            $stmt->execute([$name, $email, $hash, $phone]);

            $qs = ['registered' => '1'];
            if ($redirect !== '') {
                $qs['redirect'] = $redirect;
            }
            header('Location: login.php?' . http_build_query($qs));
            exit;
        } catch (PDOException $ex) {
            $error = 'An account with this email already exists.';
        }
    }
}

$pageTitle  = 'Register — SkyBook';
$activePage = '';
include __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="auth-card card">
    <h1>Create Customer Account</h1>
    <p class="muted">Register first, then sign in with your email and password to book seats.</p>

    <?php if ($error): ?>
      <div class="alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="form-stack">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <?php if ($redirect !== ''): ?>
        <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
      <?php endif; ?>

      <div class="field">
        <label for="full_name">Full Name</label>
        <input type="text" name="full_name" id="full_name" required>
      </div>
      <div class="field">
        <label for="email">Email Address</label>
        <input type="email" name="email" id="email" required>
      </div>
      <div class="field">
        <label for="phone">Phone</label>
        <input type="text" name="phone" id="phone" required placeholder="+880 17XX-XXXXXX">
      </div>
      <div class="field">
        <label for="password">Password (min 6 chars)</label>
        <input type="password" name="password" id="password" required minlength="6">
      </div>

      <button type="submit" class="btn btn-primary">Create Account</button>
    </form>

    <p class="muted" style="margin-top: 16px;">
      Already have an account?
      <a href="login.php<?= $redirect !== '' ? '?redirect=' . e(urlencode($redirect)) : '' ?>">Sign in</a>
    </p>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
