<?php
declare(strict_types=1);
// One self-service entry point. The authenticated server-side role chooses the content,
// never a request parameter or a role selected in the browser.
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_staff_portal.php';
const GL_SHARED_DASHBOARD=true;
if(glStaffCurrent($pdo)){
    require __DIR__.'/staff_dashboard.php';
    return;
}
if(guest()){
    require __DIR__.'/mybooking.php';
    return;
}
redirect('login.php');
