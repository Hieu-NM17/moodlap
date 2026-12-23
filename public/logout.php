<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

logout_user();
redirect('login.php');
