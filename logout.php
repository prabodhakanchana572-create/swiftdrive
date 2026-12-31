<?php
require_once __DIR__ . '/includes/auth.php';
logout_user();
set_flash('success', 'You have been signed out.');
header('Location: login.php');
exit;
