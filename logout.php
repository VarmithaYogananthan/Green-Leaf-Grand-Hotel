<?php require __DIR__.'/config.php';verifyCsrf();$_SESSION=[];session_regenerate_id(true);flash('Logged out.','success');redirect('index.php');
