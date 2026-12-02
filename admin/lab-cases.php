<?php
/**
 * Lab Cases - Removed from system. Redirect to dashboard.
 */
require_once '../includes/auth.php';
requireRole(['admin', 'staff']);
header('Location: dashboard.php');
exit;
