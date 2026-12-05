<?php
define('PUBLIC_PAGE', true);
require_once 'config.php';
require_once 'security.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    logout_user();
}
header('Location: login.php');
exit;
