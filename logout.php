<?php
require __DIR__.'/config.php';
verifyCsrf();
require_once __DIR__.'/greenleaf_availability.php';
$switchId=(int)($_POST['switch_room_id']??0);
$destination = ($_SESSION['role'] ?? '') === 'admin' ? 'admin_login.php' : 'index.php';
if($switchId>0&&guest()&&activeRoom($switchId))$destination='login.php?room_id='.$switchId.glDateSuffix($_POST);
$_SESSION = [];
session_regenerate_id(true);
flash('Logged out.', 'success');
redirect($destination);
