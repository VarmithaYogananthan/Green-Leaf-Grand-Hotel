<?php
declare(strict_types=1);
const GL_ADMIN_SESSION=true;
const GL_ADMIN_PRESENCE_REQUEST=true;
require __DIR__.'/config.php';
header('Cache-Control: no-store, private');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);exit('{"ok":false}');}
if (!guest()) {http_response_code(401);exit('{"ok":false}');}
verifyCsrf();
$action=$_POST['action']??'';
if($action==='logout'){
    glAdminSessionEnd();
    exit('{"ok":true}');
}
if($action!=='heartbeat'){http_response_code(400);exit('{"ok":false}');}
glAdminSessionTouch(($_POST['active']??'')==='1');
echo '{"ok":true}';
