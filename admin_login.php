<?php
declare(strict_types=1);
const GL_ADMIN_SESSION = true;

// Only this entry point enables administrator authentication.
const HOTEL_ADMIN_LOGIN = true;
require __DIR__.'/login.php';
