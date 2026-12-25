<?php
require __DIR__.'/config.php';
verifyCsrf();
$destination = ($_SESSION['role'] ?? '') === 'admin' ? 'admin_login.php' : 'index.php';
$_SESSION = [];
session_regenerate_id(true);
flash('Logged out.', 'success');
redirect($destination);
