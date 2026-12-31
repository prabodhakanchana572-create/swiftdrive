<?php
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(405);
    swiftdrive_send_redirect(app_base_url() . 'index.php');
}

logout_user();
set_flash('success', 'You have been signed out.');
header('Location: ' . app_base_url() . 'login.php');
exit;
