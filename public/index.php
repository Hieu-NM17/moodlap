<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}
redirect('login.php');
