<?php
declare(strict_types=1);

/**
 * Shared Moodle Boost + Theme ILAP Header Layout.
 * Expected optional variables before including:
 * - $pageTitle (string)
 * - $pageId (string) e.g., 'page-my-index', 'page-mod-quiz-attempt', 'page-mod-quiz-review'
 * - $activeNav (string) 'dashboard' | 'courses' | 'space'
 * - $breadcrumbs (array of ['label' => ..., 'url' => ...|null])
 */

$user = current_user();
$studyModeActive = is_study_mode_active($user);
$pageTitle = $pageTitle ?? t('app_name');
$pageId = $pageId ?? 'page-moodlap';
$activeNav = $activeNav ?? '';
$breadcrumbs = $breadcrumbs ?? [];
$currentLang = current_lang();

$bodyClasses = [];
if ($studyModeActive) {
    $bodyClasses[] = 'local-studymode-active';
}

// Relative return path for Study Mode toggle and language switch
$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$basePrefix = rtrim(base_url(''), '/');
$relativeReturn = 'dashboard.php';
if ($reqUri !== '') {
    $pathOnly = $reqUri;
    if ($basePrefix !== '' && str_starts_with($pathOnly, $basePrefix)) {
        $pathOnly = substr($pathOnly, strlen($basePrefix));
    }
    $relativeReturn = ltrim($pathOnly, '/') ?: 'dashboard.php';
}
$flashes = flash_pop_all();
?>
<!DOCTYPE html>
<html lang="<?= e($currentLang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(t('app_name')) ?></title>
    <!-- Bootstrap 5 (Moodle Boost base) & FontAwesome 6 via CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(base_url('assets/css/boost-ilap.css')) ?>" rel="stylesheet">
    <link href="<?= e(base_url('assets/css/studytimer.css')) ?>" rel="stylesheet">
    <link href="<?= e(base_url('assets/css/studytime.css')) ?>" rel="stylesheet">
</head>
<body id="<?= e($pageId) ?>" class="<?= e(implode(' ', $bodyClasses)) ?>">

<nav class="navbar navbar-expand-lg boost-navbar fixed-top">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand" href="<?= e(base_url($user ? 'dashboard.php' : 'login.php')) ?>">
            <span class="brand-badge"><i class="fa-solid fa-graduation-cap"></i></span>
            <span><?= e(t('app_name')) ?></span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#boostNavbarMain" aria-controls="boostNavbarMain" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="boostNavbarMain">
            <?php if ($user): ?>
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= e(base_url('dashboard.php')) ?>">
                            <?= e(t('nav_dashboard')) ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeNav === 'courses' ? 'active' : '' ?>" href="<?= e(base_url('courses.php')) ?>">
                            <?= e(t('nav_courses')) ?>
                        </a>
                    </li>
                </ul>

                <!-- Right utility controls (faithful to Moodle Boost + ILAP navbar callbacks) -->
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <?php if ($studyModeActive): ?>
                        <!-- My Study Space button (local_studymode) -->
                        <a href="<?= e(base_url('space.php')) ?>"
                           class="btn btn-sm <?= $activeNav === 'space' ? 'btn-primary' : 'btn-outline-primary' ?> text-nowrap"
                           title="<?= e(t('nav_space_title')) ?>">
                            <i class="fa-solid fa-book me-1" aria-hidden="true"></i>
                            <span class="d-none d-md-inline"><?= e(t('nav_space')) ?></span>
                        </a>

                        <!-- Pomodoro & Quiz Pacing toggle button (local_studytimer) -->
                        <button type="button"
                                id="local-studytimer-nav-toggle"
                                class="local-studytimer-nav-btn"
                                title="<?= e(t('nav_timer_toggle')) ?>"
                                aria-expanded="false"
                                aria-controls="local-studytimer-popup">
                            <i class="fa-regular fa-clock fa-lg" aria-hidden="true"></i>
                            <span id="local-studytimer-nav-badge" class="local-studytimer-nav-badge d-none">25:00</span>
                        </button>
                    <?php endif; ?>

                    <!-- Study Mode Switch (local_studymode) -->
                    <form method="post" action="<?= e(base_url('studymode_toggle.php')) ?>" class="d-flex align-items-center m-0 me-1"
                          title="<?= e($studyModeActive ? t('nav_studymode_toggle_off') : t('nav_studymode_toggle_on')) ?>">
                        <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="returnurl" value="<?= e($relativeReturn) ?>">
                        <input type="hidden" name="enable" value="<?= $studyModeActive ? '0' : '1' ?>">
                        <div class="form-check form-switch m-0 d-flex align-items-center">
                            <input class="form-check-input mt-0"
                                   type="checkbox"
                                   role="switch"
                                   id="local-studymode-switch"
                                   <?= $studyModeActive ? 'checked' : '' ?>
                                   onchange="this.form.submit()">
                            <label class="form-check-label ms-1 small fw-semibold text-nowrap <?= $studyModeActive ? 'text-primary' : 'text-secondary' ?>"
                                   for="local-studymode-switch">
                                <?= e($studyModeActive ? t('nav_studymode_on') : t('nav_studymode_off')) ?>
                            </label>
                        </div>
                    </form>

                    <!-- Language switch VI / EN -->
                    <a href="<?= e(base_url('lang.php?lang=' . ($currentLang === 'vi' ? 'en' : 'vi') . '&return=' . rawurlencode($relativeReturn))) ?>"
                       class="btn btn-sm btn-light border text-uppercase fw-semibold"
                       title="Switch language (VI / EN)">
                        <?= $currentLang === 'vi' ? 'VI' : 'EN' ?>
                    </a>

                    <!-- User menu -->
                    <div class="dropdown">
                        <button class="btn btn-sm btn-light border dropdown-toggle d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold" style="width:24px;height:24px;font-size:0.72rem;">
                                <?= e(mb_strtoupper(mb_substr($user['fullname'], 0, 1))) ?>
                            </span>
                            <span class="d-none d-lg-inline small fw-medium"><?= e($user['fullname']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li class="px-3 py-1">
                                <div class="fw-semibold small"><?= e($user['fullname']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">@<?= e($user['username']) ?></div>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= e(base_url('dashboard.php')) ?>"><i class="fa-solid fa-gauge me-2 text-muted"></i><?= e(t('nav_dashboard')) ?></a></li>
                            <?php if ($studyModeActive): ?>
                                <li><a class="dropdown-item" href="<?= e(base_url('space.php')) ?>"><i class="fa-solid fa-book me-2 text-muted"></i><?= e(t('nav_space')) ?></a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="<?= e(base_url('logout.php')) ?>"><i class="fa-solid fa-right-from-bracket me-2"></i><?= e(t('nav_logout')) ?></a></li>
                        </ul>
                    </div>
                </div>
            <?php else: ?>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <a href="<?= e(base_url('lang.php?lang=' . ($currentLang === 'vi' ? 'en' : 'vi') . '&return=' . rawurlencode($relativeReturn))) ?>"
                       class="btn btn-sm btn-light border text-uppercase fw-semibold">
                        <?= $currentLang === 'vi' ? 'VI' : 'EN' ?>
                    </a>
                    <a href="<?= e(base_url('login.php')) ?>" class="btn btn-sm btn-outline-primary"><?= e(t('nav_login')) ?></a>
                    <a href="<?= e(base_url('register.php')) ?>" class="btn btn-sm btn-primary"><?= e(t('nav_register')) ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>

<main class="boost-page-wrapper">
    <?php if (!empty($breadcrumbs)): ?>
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <?php foreach ($breadcrumbs as $idx => $crumb): ?>
                    <?php $isLast = $idx === count($breadcrumbs) - 1; ?>
                    <li class="breadcrumb-item <?= $isLast ? 'active' : '' ?>" <?= $isLast ? 'aria-current="page"' : '' ?>>
                        <?php if (!$isLast && !empty($crumb['url'])): ?>
                            <a href="<?= e($crumb['url']) ?>" class="text-decoration-none"><?= e($crumb['label']) ?></a>
                        <?php else: ?>
                            <?= e($crumb['label']) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </nav>
    <?php endif; ?>

    <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
            <?= e($f['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>
