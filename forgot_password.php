<?php

require __DIR__ . '/config.php';
$staffRecovery = defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION;

$error = '';
$success = false;


// CHECK EMAIL CONFIGURATION

$mailReady = mailReady();

// CHECK WEBSITE URL

$base = (string) cfg('base_url');

$host = (string)(
    parse_url($base, PHP_URL_HOST) ?: ''
);

$local = in_array(
    strtolower($host),
    ['localhost', '127.0.0.1'],
    true
);

$secureLink =
    parse_url($base, PHP_URL_SCHEME) === 'https'
    || $local;


// HANDLE FORM SUBMISSION

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $email = strtolower(
        trim((string)($_POST['email'] ?? ''))
    );


    // SMTP CONFIGURATION CHECK

    if (!$mailReady || !$secureLink) {

        $error = 'Password reset email is not configured. Contact the hotel administrator.';

    }


    // EMAIL VALIDATION

    elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 190
    ) {

        $error = 'Please enter a valid email address.';

    }


    // RATE LIMIT

    elseif (
        (int)($_SESSION['reset_request_after'] ?? 0)
        > time()
    ) {

        $error = 'Please wait one minute before requesting another reset link.';

    } else {

        $_SESSION['reset_request_after'] =
            time() + 60;

        $success = true;

        try {

            // FIND CUSTOMER

            $stmt = $pdo->prepare(
                "SELECT id, email
                 FROM hms_users
                 WHERE email = ? AND role = ?
                 LIMIT 1"
            );

            $stmt->execute([$email,$staffRecovery?'admin':'customer']);

            $user = $stmt->fetch();


            if ($user) {

                // CHECK RECENT RESET REQUEST

                $stmt = $pdo->prepare(
                    "SELECT created_at
                     FROM hms_password_resets
                     WHERE user_id = ?
                     ORDER BY id DESC
                     LIMIT 1"
                );

                $stmt->execute([
                    (int)$user['id']
                ]);

                $last = $stmt->fetchColumn();


                if (
                    !$last ||
                    strtotime((string)$last)
                        <= time() - 120
                ) {

                    // Revoke prior links before issuing a new one, including links whose
                    // delivery failed before the request finished.
                    $pdo->prepare('UPDATE hms_password_resets SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL')
                        ->execute([(int)$user['id']]);

                    // GENERATE SECURE TOKEN

                    $token = bin2hex(
                        random_bytes(32)
                    );

                    $tokenHash = hash(
                        'sha256',
                        $token
                    );


                    // SAVE TOKEN

                    $stmt = $pdo->prepare(
                        "INSERT INTO hms_password_resets
                        (
                            user_id,
                            token_hash,
                            expires_at,
                            created_at
                        )
                        VALUES
                        (
                            ?, ?, UTC_TIMESTAMP() + INTERVAL 10 MINUTE, UTC_TIMESTAMP()
                        )"
                    );

                    $stmt->execute([
                        (int)$user['id'],
                        $tokenHash
                    ]);

                    $resetId = (int)$pdo->lastInsertId();


                    // CREATE RESET LINK

                    $link = baseUrl(
                        ($staffRecovery?'admin_reset_password.php':'reset_password.php').'?token=' .
                        rawurlencode($token)
                    );


                    // EMAIL CONTENT

                    $body =
                        "Green Leaf Grand Hotel\n\n" .

                        "Someone requested a password reset.\n\n" .

                        "Click the link below:\n" .

                        $link . "\n\n" .

                        "This link expires in 10 minutes.\n\n" .

                        "If you did not request this, ignore this email.";


                    // SEND EMAIL

                    $sent = sendEmail(
                        $email,
                        'Green Leaf Grand - Password Reset',
                        $body,
                        null,
                        'password_reset'
                    );


                    // DISABLE TOKEN IF EMAIL FAILED

                    if (!$sent) {

                        $pdo->prepare(
                            "UPDATE hms_password_resets
                             SET used_at = UTC_TIMESTAMP()
                             WHERE id = ?"
                        )->execute([$resetId]);

                    }

                }

            }

        } catch (Throwable $e) {

            error_log(
                'Password reset request failed: ' .
                $e->getMessage()
            );

        }

    }

}


// PAGE HEADER

uiHeader('Forgot password', $staffRecovery);

?>

<section class="panel" style="max-width:530px;margin:auto">

    <h1>Forgot Password?</h1>

    <p>
        Enter your registered email address.
        We will send you a password reset link.
    </p>


    <?php if ($error !== ''): ?>

    <div class="alert error">

        <?= h($error) ?>

    </div>

    <?php endif; ?>


    <?php if ($success): ?>

    <div class="alert success">

        If an account exists for that email and delivery succeeds,
        a reset link will be sent. It expires 10 minutes after issue.

        Check your inbox and spam folder.

    </div>

    <?php endif; ?>


    <form method="post">

        <?= csrfInput() ?>


        <label for="resetEmail">

            Email Address

        </label>


        <input id="resetEmail" name="email" type="email" autocomplete="email" maxlength="190" required>


        <button type="submit" style="margin-top:14px">

            Send Reset Link

        </button>

    </form>


    <p style="margin-top:20px">

        <a href="<?= $staffRecovery ? 'admin_login.php' : 'login.php' ?>">

            Back to Login

        </a>

    </p>

</section>

<?php uiFooter(); ?>
