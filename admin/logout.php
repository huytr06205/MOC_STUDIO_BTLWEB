<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

destroy_app_session();
header('Location: login.php');
exit;
