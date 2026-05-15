<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

logoutUser();

header('Location: login.php');
exit;