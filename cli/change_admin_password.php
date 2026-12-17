<?php
declare(strict_types=1);

// Run this script from the command line only.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require dirname(__DIR__) . '/config.php';

function ask(string $message): string
{
    echo $message;

    $input = fgets(STDIN);

    if ($input === false) {
        fwrite(STDERR, "Input cancelled.\n");
        exit(1);
    }

    return trim($input);
}

// 1. Find the existing admin account.
$email = strtolower(ask("Admin email: "));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid email address.\n");
    exit(1);
}

$stmt = $pdo->prepare(
    "SELECT id
     FROM hms_users
     WHERE email = ? AND role = 'admin'
     LIMIT 1"
);

$stmt->execute([$email]);
$admin = $stmt->fetch();

if (!$admin) {
    fwrite(STDERR, "Admin account not found.\n");
    exit(1);
}

// 2. Read and validate the new password.
$password = ask("New password (may be visible in terminal): ");

$validPassword =
    strlen($password) >= 8 &&
    strlen($password) <= 72 &&
    preg_match('/[A-Z]/', $password) === 1 &&
    preg_match('/[a-z]/', $password) === 1 &&
    preg_match('/[0-9]/', $password) === 1 &&
    preg_match('/[^A-Za-z0-9\s]/', $password) === 1 &&
    preg_match('/\A[!-~]+\z/D', $password) === 1;

if (!$validPassword) {
    fwrite(
        STDERR,
        "Invalid password. Use 8-72 characters with uppercase, "
        . "lowercase, number and symbol. Do not use spaces.\n"
    );
    exit(1);
}

// 3. Confirm the password.
$confirmation = ask("Confirm new password (may be visible): ");

if (!hash_equals($password, $confirmation)) {
    fwrite(STDERR, "Passwords do not match. Nothing changed.\n");
    exit(1);
}

// 4. Hash the password before saving it.
$hash = password_hash($password, PASSWORD_DEFAULT);

unset($password, $confirmation);

if ($hash === false) {
    fwrite(STDERR, "Password hashing failed.\n");
    exit(1);
}

// 5. Update only the selected admin account.
try {
    $update = $pdo->prepare(
        "UPDATE hms_users
         SET password_hash = ?,
             failed_logins = 0,
             locked_until = NULL
         WHERE id = ? AND role = 'admin'"
    );

    $update->execute([$hash, $admin['id']]);

    if ($update->rowCount() !== 1) {
        fwrite(STDERR, "Password was not updated.\n");
        exit(1);
    }

    echo "\nAdmin password changed successfully.\n";
} catch (PDOException $e) {
    error_log('Admin password update failed: ' . $e->getMessage());
    fwrite(STDERR, "Password update failed.\n");
    exit(1);
}
