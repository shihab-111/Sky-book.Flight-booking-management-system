<?php
// login.php — MySQL Role-Based Authentication (PDO + password_verify)
require_once __DIR__ . '/config/db.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$redirect     = safe_redirect($_GET['redirect'] ?? $_POST['redirect'] ?? '', '');
$isAdminLogin = ($redirect === 'admin.php');
$error        = '';
$notice       = isset($_GET['registered']) ? 'Account created! Sign in with your registered email and password.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT user_id, full_name, email, password_hash, role FROM User WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($pass, $user['password_hash'])) {
        if ($isAdminLogin && (($user['role'] ?? '') !== 'admin' || strtolower((string)$user['email']) !== 'admin@skybook.com')) {
            $error = 'Only the fixed administrator account can sign in here.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'user_id'   => (int)$user['user_id'],
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'role'      => $user['role'],
            ];
            if ($redirect !== '') {
                header('Location: ' . $redirect);
            } else {
                header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : 'index.php'));
            }
            exit;
        }
    } else {
        $error = 'Invalid email or password.';
    }
}

$pageTitle  = $isAdminLogin ? 'Administrator Sign In — SkyBook' : 'Sign In — SkyBook';
$activePage = '';
include __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="auth-card card">
    <h1><?= $isAdminLogin ? 'Administrator Sign In' : 'Sign in to SkyBook' ?></h1>
    <p class="muted">
      <?= $isAdminLogin
        ? 'Sign in with the fixed administrator email and password.'
        : 'Sign in with your registered customer email & password, or the fixed administrator credentials.' ?>
    </p>

    <?php if ($notice): ?>
      <div class="card" style="margin: 14px 0; border-color: #BBF7D0; background: #F0FDF4; color: #166534;">
        <?= e($notice) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="form-stack">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <?php if ($redirect !== ''): ?>
        <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
      <?php endif; ?>
      <div class="field">
        <label for="email">Email</label>
        <input type="email" name="email" id="email" required placeholder="<?= $isAdminLogin ? 'admin@skybook.com' : 'you@example.com' ?>">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" name="password" id="password" required>
      </div>
      <button type="submit" class="btn btn-primary">Sign In</button>
    </form>

    <?php if (!$isAdminLogin): ?>
      <p class="muted" style="margin-top: 16px;">
        New customer? <a href="register.php<?= $redirect !== '' ? '?redirect=' . e(urlencode($redirect)) : '' ?>">Register first to book seats</a>
      </p>
    <?php endif; ?>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
