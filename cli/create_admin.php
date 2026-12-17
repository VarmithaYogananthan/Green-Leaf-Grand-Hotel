<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require dirname(__DIR__) . '/config.php';

function ask(string $label): string
{
    echo $label;
    $value = fgets(STDIN);

    if ($value === false) {
        fwrite(STDERR, "Input cancelled.\n");
        exit(1);
    }

    return trim($value);
}

$name  = ask("Admin name: ");
$email = strtolower(ask("Admin email: "));
$phone = ask("Phone (+94..., optional): ");
$pass  = ask("Password: ");

$validPassword =
    strlen($pass) >= 8 &&
    strlen($pass) <= 72 &&
    preg_match('/[A-Z]/', $pass) &&
    preg_match('/[a-z]/', $pass) &&
    preg_match('/[0-9]/', $pass) &&
    preg_match('/[^A-Za-z0-9\s]/', $pass) &&
    preg_match('/\A[!-~]+\z/D', $pass);

$validPhone =
    $phone === '' ||
    preg_match('/^\+[1-9][0-9]{7,14}$/', $phone);

if (
    strlen($name) < 2 ||
    strlen($name) > 160 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !$validPhone ||
    !$validPassword
) {
    fwrite(STDERR, "Invalid details. Admin not created.\n");
    exit(1);
}

$check = $pdo->prepare(
    'SELECT id FROM hms_users WHERE email = ?'
);
$check->execute([$email]);

if ($check->fetch()) {
    fwrite(
        STDERR,
        "This email already has an account. Admin not created.\n"
    );
    exit(1);
}

$hash = password_hash($pass, PASSWORD_DEFAULT);
unset($pass);

if ($hash === false) {
    fwrite(STDERR, "Password hashing failed.\n");
    exit(1);
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO hms_users
            (name, email, phone, password_hash, role)
         VALUES (?, ?, ?, ?, 'admin')"
    );

    $stmt->execute([$name, $email, $phone, $hash]);

    echo "\nAdmin account created successfully.\n";
    echo "Email OTP must be configured before login.\n";
} catch (PDOException $e) {
    error_log('Admin creation failed: ' . $e->getMessage());
    fwrite(STDERR, "Admin creation failed.\n");
    exit(1);
}
