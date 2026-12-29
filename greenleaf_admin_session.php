<?php
declare(strict_types=1);

// Short presence lease covers lost tab-close events, suspended browsers and sleeping machines.
const GL_ADMIN_IDLE_SECONDS = 300;
const GL_ADMIN_PRESENCE_SECONDS = 90;
function glAdminSessionBegin(): void {
    $_SESSION['gl_admin_activity'] = $_SESSION['gl_admin_presence'] = time();
}
function glAdminSessionValid(array $session, int $now): bool {
    $activity=$session['gl_admin_activity']??null;
    $presence=$session['gl_admin_presence']??null;
    return is_int($activity)&&is_int($presence)&&$activity<=$now&&$presence<=$now
        && $now-$activity<GL_ADMIN_IDLE_SECONDS && $now-$presence<GL_ADMIN_PRESENCE_SECONDS;
}
function glAdminSessionEnd(): void {
    $_SESSION=['gl_portal_scope'=>'admin'];
    session_regenerate_id(true);
}
function glAdminSessionTouch(bool $active): void {
    $_SESSION['gl_admin_presence']=time();
    if($active) $_SESSION['gl_admin_activity']=time();
}
