<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$errors = [];
$form = ['username' => '', 'email' => '', 'fullname' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form['username'] = trim((string) ($_POST['username'] ?? ''));
    $form['email'] = trim((string) ($_POST['email'] ?? ''));
    $form['fullname'] = trim((string) ($_POST['fullname'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $form['username'])) {
        $errors[] = current_lang() === 'en'
            ? 'Username must be 3–50 alphanumeric characters (., _, - allowed).'
            : 'Tên đăng nhập phải từ 3–50 ký tự chữ, số hoặc . _ -';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = current_lang() === 'en' ? 'Invalid email address.' : 'Địa chỉ email không hợp lệ.';
    }
    if (mb_strlen($form['fullname']) < 2) {
        $errors[] = current_lang() === 'en' ? 'Full name is required.' : 'Vui lòng nhập họ và tên.';
    }
    if (strlen($password) < 6) {
        $errors[] = current_lang() === 'en' ? 'Password must be at least 6 characters.' : 'Mật khẩu phải có ít nhất 6 ký tự.';
    }
    if ($password !== $confirm) {
        $errors[] = current_lang() === 'en' ? 'Passwords do not match.' : 'Xác nhận mật khẩu không khớp.';
    }

    if (empty($errors)) {
        $pdo = db();
        $stmtCheck = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmtCheck->execute([$form['username'], $form['email']]);
        if ($stmtCheck->fetch()) {
            $errors[] = current_lang() === 'en'
                ? 'Username or email is already taken.'
                : 'Tên đăng nhập hoặc email đã được sử dụng.';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, fullname, study_mode, lang)
                 VALUES (?, ?, ?, ?, 0, ?)'
            );
            $stmt->execute([
                $form['username'],
                $form['email'],
                password_hash($password, PASSWORD_DEFAULT),
                $form['fullname'],
                current_lang(),
            ]);
            $newUserId = (int) $pdo->lastInsertId();

            // Auto-create default personal Question Bank category
            $stmtCat = $pdo->prepare('INSERT INTO question_categories (user_id, name, description) VALUES (?, ?, ?)');
            $stmtCat->execute([
                $newUserId,
                current_lang() === 'en' ? 'My Question Bank' : 'Ngân hàng câu hỏi của tôi',
                '',
            ]);

            $stmtUser = $pdo->prepare('SELECT * FROM users WHERE id = ?');
            $stmtUser->execute([$newUserId]);
            login_user($stmtUser->fetch());
            redirect('dashboard.php');
        }
    }
}

$pageTitle = t('register_title');
$pageId = 'page-register-index';
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-auth-card">
    <div class="text-center mb-4">
        <h1 class="h4 fw-bold mb-1"><?= e(t('register_title')) ?></h1>
        <p class="text-muted small mb-0"><?= e(t('app_tagline')) ?></p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger py-2 small">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(base_url('register.php')) ?>">
        <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
        <div class="mb-3">
            <label for="fullname" class="form-label small fw-semibold"><?= e(t('fullname')) ?></label>
            <input type="text" class="form-control" id="fullname" name="fullname" value="<?= e($form['fullname']) ?>" required>
        </div>
        <div class="mb-3">
            <label for="username" class="form-label small fw-semibold"><?= e(t('username')) ?></label>
            <input type="text" class="form-control" id="username" name="username" value="<?= e($form['username']) ?>" required>
        </div>
        <div class="mb-3">
            <label for="email" class="form-label small fw-semibold"><?= e(t('email')) ?></label>
            <input type="email" class="form-control" id="email" name="email" value="<?= e($form['email']) ?>" required>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label small fw-semibold"><?= e(t('password')) ?></label>
            <input type="password" class="form-control" id="password" name="password" minlength="6" required>
        </div>
        <div class="mb-3">
            <label for="password_confirm" class="form-label small fw-semibold"><?= e(t('password_confirm')) ?></label>
            <input type="password" class="form-control" id="password_confirm" name="password_confirm" minlength="6" required>
        </div>
        <button type="submit" class="btn btn-primary w-100 fw-semibold"><?= e(t('register_btn')) ?></button>
    </form>

    <div class="text-center small text-muted mt-3">
        <?= e(t('have_account')) ?>
        <a href="<?= e(base_url('login.php')) ?>" class="fw-semibold text-decoration-none"><?= e(t('login_btn')) ?></a>
    </div>
</div>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
