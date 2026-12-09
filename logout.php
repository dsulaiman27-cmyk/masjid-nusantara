<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    redirect('login.php');
}

auth_logout();
header('Location: ' . base_url('login.php?logout=1'));
exit;
