<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($usernameInput === '' || $password === '') {
        $error = t('err_invalid_login');
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$usernameInput, $usernameInput]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            login_user($user);
            redirect('dashboard.php');
        } else {
            $error = t('err_invalid_login');
        }
    }
}

$pageTitle = t('login_title');
$pageId = 'page-login-index';
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-auth-card">
    <div class="text-center mb-4">
        <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white mb-2" style="width:48px;height:48px;font-size:1.4rem;">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>
        <h1 class="h4 fw-bold mb-1"><?= e(t('login_title')) ?></h1>
        <p class="text-muted small mb-0"><?= e(t('app_tagline')) ?></p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(base_url('login.php')) ?>">
        <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
        <div class="mb-3">
            <label for="username" class="form-label small fw-semibold"><?= e(t('username')) ?> / <?= e(t('email')) ?></label>
            <input type="text" class="form-control" id="username" name="username" value="<?= e($usernameInput) ?>" required autofocus>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label small fw-semibold"><?= e(t('password')) ?></label>
            <input type="password" class="form-control" id="password" name="password" required>
        </div>
        <button type="submit" class="btn btn-primary w-100 fw-semibold"><?= e(t('login_btn')) ?></button>
    </form>

    <div class="alert alert-info mt-3 mb-3 py-2 px-3 small">
        <div class="fw-semibold mb-1"><i class="fa-solid fa-circle-info me-1"></i><?= e(t('demo_hint')) ?></div>
        <code>student</code> / <code>1</code>
    </div>

    <div class="text-center small text-muted">
        <?= e(t('no_account')) ?>
        <a href="<?= e(base_url('register.php')) ?>" class="fw-semibold text-decoration-none"><?= e(t('register_btn')) ?></a>
    </div>
</div>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
