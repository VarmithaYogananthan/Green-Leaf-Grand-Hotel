<?php
declare(strict_types=1);
const GL_ADMIN_SESSION = true;
require __DIR__.'/config.php';
requireAdmin();
verifyCsrf();
$_SESSION=['gl_portal_scope'=>'admin'];
session_regenerate_id(true);
flash('Logged out.','success');
redirect('admin_login.php');
