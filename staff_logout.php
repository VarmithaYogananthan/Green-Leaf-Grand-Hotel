<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_staff_portal.php';
glStaffHeaders();
verifyCsrf();
unset($_SESSION['gl_staff_auth'],$_SESSION['gl_staff_password_attempts'],$_SESSION['csrf']);
session_regenerate_id(true);
redirect('staff_login.php');
