<?php

// SECURITY HEADERS

header('Referrer-Policy: no-referrer');

header('Cache-Control: no-store, private');


require __DIR__ . '/config.php';


$error = '';

$complete = false;
$staffReset = defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION;


// GET RESET TOKEN

$token = (string)(
    $_POST['token']
    ?? $_GET['token']
    ?? ''
);


$tokenValid = (bool)preg_match(
    '/\A[a-f0-9]{64}\z/D',
    $token
);


// HANDLE PASSWORD RESET

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();


    $password = (string)(
        $_POST['password'] ?? ''
    );

    $confirm = (string)(
        $_POST['confirm_password'] ?? ''
    );


    // TOKEN VALIDATION

    if (!$tokenValid) {

        $error = 'Invalid or expired reset link. Request a new one.';

    }


    // PASSWORD VALIDATION

    elseif (
        strlen($password) < 8 ||
        strlen($password) > 72 ||

        !preg_match('/[A-Z]/', $password) ||

        !preg_match('/[a-z]/', $password) ||

        !preg_match('/[0-9]/', $password) ||

        !preg_match(
            '/[^A-Za-z0-9\s]/',
            $password
        ) ||

        !preg_match(
            '/\A[\x21-\x7E]+\z/D',
            $password
        )
    ) {

        $error = 'Use 8-72 characters with uppercase, lowercase, a number and a symbol. No spaces.';

    }


    // CONFIRM PASSWORD

    elseif (
        !hash_equals(
            $password,
            $confirm
        )
    ) {

        $error = 'Passwords do not match.';

    } else {

        try {

            $pdo->beginTransaction();


            // LOCK AND VERIFY RESET TOKEN

            $stmt = $pdo->prepare(
                "SELECT p.id, p.user_id
                 FROM hms_password_resets p JOIN hms_users u ON u.id=p.user_id

                 WHERE p.token_hash = ? AND u.role = ?

                 AND p.used_at IS NULL

                 AND p.expires_at > UTC_TIMESTAMP() AND p.created_at > UTC_TIMESTAMP() - INTERVAL 10 MINUTE

                 LIMIT 1

                 FOR UPDATE"
            );


            $stmt->execute([
                hash('sha256', $token),$staffReset?'admin':'customer'
            ]);


            $reset = $stmt->fetch();


            if (!$reset) {

                $pdo->rollBack();

                $error = 'Invalid or expired reset link. Request a new one.';

            } else {

                // HASH NEW PASSWORD

                $hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );


                // UPDATE CUSTOMER PASSWORD

                $stmt = $pdo->prepare(
                    "UPDATE hms_users

                     SET password_hash = ?,
                         failed_logins = 0,
                         locked_until = NULL

                     WHERE id = ?"
                );


                $stmt->execute([
                    $hash,
                    (int)$reset['user_id']
                ]);


                // INVALIDATE ALL RESET LINKS

                $pdo->prepare(
                    "UPDATE hms_password_resets

                     SET used_at = UTC_TIMESTAMP()

                     WHERE user_id = ?

                     AND used_at IS NULL"
                )->execute([
                    (int)$reset['user_id']
                ]);


                // INVALIDATE OLD LOGIN OTPs

                $pdo->prepare(
                    "UPDATE hms_otps

                     SET used_at = UTC_TIMESTAMP()

                     WHERE user_id = ?

                     AND used_at IS NULL"
                )->execute([
                    (int)$reset['user_id']
                ]);


                $roleQuery = $pdo->prepare('SELECT role FROM hms_users WHERE id=?');
                $roleQuery->execute([(int)$reset['user_id']]);
                $staffReset = $roleQuery->fetchColumn() === 'admin';
                $pdo->commit();


                $complete = true;


                // CLEAR CURRENT SESSION

                $_SESSION = [];

                session_regenerate_id(true);

            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();

            }

            error_log(
                'Password reset failed: ' .
                $e->getMessage()
            );

            $error = 'Unable to reset password right now. Please try again.';

        }

    }

}


// VALIDATE TOKEN WHEN PAGE OPENS

if (
    !$complete &&
    $tokenValid &&
    $_SERVER['REQUEST_METHOD'] !== 'POST'
) {

    $stmt = $pdo->prepare(
        "SELECT p.id

         FROM hms_password_resets p JOIN hms_users u ON u.id=p.user_id

         WHERE p.token_hash = ? AND u.role = ?

         AND p.used_at IS NULL

         AND p.expires_at > UTC_TIMESTAMP() AND p.created_at > UTC_TIMESTAMP() - INTERVAL 10 MINUTE

         LIMIT 1"
    );


    $stmt->execute([
        hash('sha256', $token),$staffReset?'admin':'customer'
    ]);


    $tokenValid = (bool)$stmt->fetchColumn();

}


// PAGE HEADER

uiHeader('Reset password', $staffReset);

?>

<section class="panel" style="max-width:530px;margin:auto">

    <h1>Reset Password</h1>


    <?php if ($complete): ?>

    <div class="alert success">

        Password changed successfully.

        Please login with your new password
        and verify your email OTP.

    </div>


    <p>

        <a class="btn" href="<?= $staffReset ? 'admin_login.php' : 'login.php' ?>">

            Go to Login

        </a>

    </p>


    <?php elseif (!$tokenValid): ?>


    <div class="alert error">

        Invalid or expired reset link.

    </div>


    <p>

        <a href="forgot_password.php">

            Request Another Link

        </a>

    </p>


    <?php else: ?>


    <?php if ($error !== ''): ?>

    <div class="alert error">

        <?= h($error) ?>

    </div>

    <?php endif; ?>


    <p>This link is valid for 10 minutes from the time it was issued.</p>
    <form method="post">

        <?= csrfInput() ?>


        <input type="hidden" name="token" value="<?= h($token) ?>">


        <!-- NEW PASSWORD -->

        <label for="password">

            New Password

        </label>


        <div class="reset-password-field"><input id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password"
            required>
            <button type="button" class="toggle-password" aria-controls="password" aria-label="Show new password">Show</button>
        </div>


        <ul class="gl-reset-rules small" id="glResetRules" aria-live="polite">
            <li data-rule="length">8–72 characters</li>
            <li data-rule="upper">Uppercase letter</li>
            <li data-rule="lower">Lowercase letter</li>
            <li data-rule="number">Number</li>
            <li data-rule="symbol">Special symbol</li>
            <li data-rule="allowed">No spaces or unsupported characters</li>
        </ul>


        <!-- CONFIRM PASSWORD -->

        <label for="confirm">

            Confirm New Password

        </label>


        <div class="reset-password-field"><input id="confirm" name="confirm_password" type="password" minlength="8" maxlength="72"
            autocomplete="new-password" required>
            <button type="button" class="toggle-password" aria-controls="confirm" aria-label="Show confirmed password">Show</button>
        </div>


        <p class="gl-password-ready" id="glResetMatch" aria-live="polite"></p>
        <script src="assets/password-reset-rules.js?v=1" defer></script>
        <!-- SUBMIT -->

        <button type="submit" style="margin-top:14px">

            Save New Password

        </button>

    </form>

    <?php endif; ?>

</section>

<?php require __DIR__.'/password_visibility.php';
uiFooter(); ?>
