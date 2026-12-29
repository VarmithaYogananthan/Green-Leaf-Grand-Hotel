<?php

declare(strict_types=1);

// ==========================================
// GREEN LEAF GRAND HOTEL
// SHARED LOGIN WITH EMAIL OTP
// ==========================================

if(($_GET['portal']??'')==='staff' && !defined('HOTEL_ADMIN_LOGIN')){require __DIR__.'/staff_login.php';return;}
require __DIR__ . '/config.php';
require_once __DIR__.'/greenleaf_availability.php';
require_once __DIR__.'/otp-status.php';
require_once __DIR__.'/stay-guide.php';

header('Cache-Control: no-store, private');
$adminPortal = defined('HOTEL_ADMIN_LOGIN') && HOTEL_ADMIN_LOGIN;
// Administrator authentication only starts at admin_login.php, never via the public login.

$roomId = $adminPortal ? 0 : (filter_var(
    $_GET['room_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
) ?: 0);

$selectedRoom = null;

if ($roomId > 0) {
    $selectedRoom = activeRoom($roomId);

    if (!$selectedRoom) {
        errorPage(
            'Room unavailable',
            'Please choose another room.',
            404
        );
    }

    $_SESSION['booking_return'] =
        'bookroom.php?id=' . (int) $selectedRoom['id'];
}

// 1. REDIRECT ALREADY LOGGED-IN CUSTOMER

if ($existingUser = guest()) {
    if($selectedRoom&&$existingUser['role']==='admin')redirect('bookroom.php?id='.$roomId);
    redirect(postLoginDestination($existingUser));
}

// 2. INITIAL VARIABLES

$error = isset($_GET['expired']) ? 'This sign-in form expired. Please enter your details again.' : '';
if ($adminPortal && ($_GET['session']??'')==='expired') $error='Your administrator session was locked. Sign in again to continue.';
$email = '';
$waitSeconds=0;


// 3. HANDLE LOGIN FORM

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Discard stale submissions. Never replay credentials or skip CSRF validation.
    if (!is_string($_POST['csrf'] ?? null) || !is_string($_SESSION['csrf'] ?? null)
        || $_SESSION['csrf'] === '' || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        $freshPage = $adminPortal ? 'admin_login.php' : 'login.php';
        header('Location: '.$freshPage.'?expired=1'.($roomId ? '&room_id='.$roomId : ''), true, 303);
        exit;
    }
    // CSRF protection
    verifyCsrf();

    $rawEmail = $_POST['email'] ?? '';
    $rawPassword = $_POST['password'] ?? '';


    // Validate submitted data types

    if (
        !is_string($rawEmail) ||
        !is_string($rawPassword)
    ) {

        $error = 'Invalid login request.';

    } else {

        $email = strtolower(trim($rawEmail));
        $password = $rawPassword;


        // ==================================
        // SESSION LOGIN ATTEMPT LIMIT
        // ==================================

        $blockUntil = (int)(
            $_SESSION['login_block_until'] ?? 0
        );


        if ($blockUntil > time()) {

            $error = 'Too many login attempts. Please try again in 15 minutes.';

        } else {

            // Clear expired session lock

            if ($blockUntil > 0) {

                unset($_SESSION['login_block_until']);

                $_SESSION['login_attempts'] = 0;

            }


            // ==================================
            // VALIDATE EMAIL AND PASSWORD INPUT
            // ==================================

            $invalid=$adminPortal ? 'Invalid email or password.' : 'Invalid email, phone number or password. If you share a phone number, use your email.';
            if (strlen($email)>190 || $email==='' || $password==='') {
                $error=$invalid;
            } else {
                try {
                    $user=loginAccount($email,$adminPortal);

                    // CHECK DATABASE ACCOUNT LOCK
                    // ==================================

                    $accountLocked = false;

                    if ($user) {

                        $lockStmt = $pdo->prepare(
                            "SELECT
                                CASE
                                    WHEN locked_until >
                                         UTC_TIMESTAMP()
                                    THEN 1
                                    ELSE 0
                                END
                             FROM hms_users
                             WHERE id = ?"
                        );

                        $lockStmt->execute([
                            (int)$user['id']
                        ]);

                        $accountLocked =
                            (bool)$lockStmt->fetchColumn();

                    }


                    if ($accountLocked) {

                        $error = 'Too many login attempts. Please try again later.';

                    }


                    // ==================================
                    // VERIFY PASSWORD
                    // ==================================

                    elseif (
                        !$user ||
                        ($adminPortal && $user['role'] !== 'admin') ||
                        (!$adminPortal && $user['role'] !== 'customer') ||
                        !password_verify(
                            $password,
                            (string)$user['password_hash']
                        )
                    ) {

                        // Update session failed attempts

                        $attempts = (int)(
                            $_SESSION['login_attempts'] ?? 0
                        ) + 1;

                        $_SESSION['login_attempts'] =
                            $attempts;


                        if ($attempts >= 5) {

                            $_SESSION['login_block_until'] =
                                time() + 900;

                        }


                        // Update database failed attempts

                        if ($user) {

                            $pdo->prepare(
                                "UPDATE hms_users

                                 SET
                                    failed_logins =
                                        LEAST(
                                            failed_logins + 1,
                                            5
                                        ),

                                    locked_until =
                                        CASE
                                            WHEN failed_logins + 1 >= 5
                                            THEN DATE_ADD(
                                                UTC_TIMESTAMP(),
                                                INTERVAL 15 MINUTE
                                            )
                                            ELSE locked_until
                                        END

                                 WHERE id = ?"
                            )->execute([
                                (int)$user['id']
                            ]);

                        }


                        $error = $invalid;

                    }


                    // ==================================
                    // PASSWORD CORRECT
                    // ==================================

                    else {

                        // Verify email configuration

                        $mailReady = mailReady();

                        if (!$mailReady) {

                            $error =
                                'Email OTP is not configured. Contact the hotel administrator.';

                        } else {

                            $userId = (int)$user['id'];

                            $portal=$adminPortal?'admin':'customer';
                            $sameSession=(int)($_SESSION['otp_user_id']??0)===$userId
                                && ($_SESSION['otp_portal']??'')===$portal;
                            $pdo->beginTransaction();


                            // Lock customer row

                            $stmt = $pdo->prepare(
                                "SELECT id

                                 FROM hms_users

                                 WHERE id = ?

                                 FOR UPDATE"
                            );

                            $stmt->execute([$userId]);


                            if (!$stmt->fetchColumn()) {

                                throw new RuntimeException(
                                    'Customer account unavailable.'
                                );

                            }


                            // ==================================
                            // OTP COOLDOWN CHECK
                            // ==================================

                            $recent=glLatestChallenge($pdo,$userId);
                            $waitSeconds=(int)$recent['remaining'];
                            if ($sameSession && $recent['usable'] && (int)$recent['id']===(int)($_SESSION['gl_otp_id']??0)) {
                                $pdo->rollBack();
                                redirect($adminPortal?'admin_verify_otp.php':'verify_otp.php');
                            }
                            if ($waitSeconds>0) {
                                $pdo->rollBack();
                                $error='A code was requested recently. Please wait before trying again.';
                            } else {
                                unset($_SESSION['otp_user_id'],$_SESSION['otp_portal'],$_SESSION['gl_otp_id']);
                                // INVALIDATE OLD OTPs
                                // ==================================

                                $pdo->prepare(
                                    "UPDATE hms_otps

                                     SET used_at =
                                         UTC_TIMESTAMP()

                                     WHERE user_id = ?

                                     AND used_at IS NULL"
                                )->execute([$userId]);


                                // ==================================
                                // GENERATE 6-DIGIT OTP
                                // ==================================

                                $otp = (string)random_int(
                                    100000,
                                    999999
                                );


                                // Hash OTP before storing

                                $otpHash = password_hash(
                                    $otp,
                                    PASSWORD_DEFAULT
                                );


                                // ==================================
                                // STORE OTP IN DATABASE
                                // ==================================

                                $stmt = $pdo->prepare(
                                    "INSERT INTO hms_otps
                                    (
                                        user_id,
                                        code_hash,
                                        attempts,
                                        expires_at,
                                        created_at
                                    )

                                    VALUES
                                    (
                                        ?,
                                        ?,
                                        0,
                                        DATE_ADD(
                                            UTC_TIMESTAMP(),
                                            INTERVAL 10 MINUTE
                                        ),
                                        UTC_TIMESTAMP()
                                    )"
                                );


                                $stmt->execute([
                                    $userId,
                                    $otpHash
                                ]);


                                $otpId = (int)
                                    $pdo->lastInsertId();


                                $pdo->commit();


                                // ==================================
                                // SEND OTP EMAIL
                                // ==================================

                                $subject =
                                    'Green Leaf Grand - Login OTP';


                                $message =
                                    "Welcome to Green Leaf Grand Hotel.\n\n" .

                                    "Your login verification code is:\n\n" .

                                    $otp . "\n\n" .

                                    "This code expires in 10 minutes.\n\n" .

                                    "Do not share this code with anyone.\n\n" .

                                    "If you did not request this login, ignore this email.";


                                $sent = sendEmail(
                                    (string)$user['email'],
                                    $subject,
                                    $message,
                                    null,
                                    'otp'
                                );


                                // ==================================
                                // EMAIL SENT SUCCESSFULLY
                                // ==================================

                                if ($sent) {

                                    // Regenerate session ID

                                    session_regenerate_id(true);


                                    // Store pending OTP user

                                    $_SESSION['otp_user_id'] =
                                        $userId;

                                    $_SESSION['otp_portal']=$portal;
                                    $_SESSION['gl_otp_id']=$otpId;


                                    // Clear session attempts

                                    $_SESSION['login_attempts'] =
                                        0;


                                    unset(
                                        $_SESSION['login_block_until']
                                    );


                                    // Reset password failure count

                                    $pdo->prepare(
                                        "UPDATE hms_users

                                         SET
                                            failed_logins = 0,
                                            locked_until = NULL

                                         WHERE id = ?"
                                    )->execute([$userId]);


                                    // Redirect to OTP page

                                    redirect($adminPortal?'admin_verify_otp.php':'verify_otp.php');

                                    exit;

                                }


                                // ==================================
                                // EMAIL SENDING FAILED
                                // ==================================

                                $pdo->prepare(
                                    "UPDATE hms_otps

                                     SET used_at =
                                         UTC_TIMESTAMP()

                                     WHERE id = ?"
                                )->execute([$otpId]);


                                $error=glDeliveryHint($pdo,(string)$user['email']);
                                $waitSeconds=(int)glLatestChallenge($pdo,$userId)['remaining'];

                            }

                        }

                    }

                } catch (Throwable $e) {

                    // Roll back unfinished transaction

                    if ($pdo->inTransaction()) {

                        $pdo->rollBack();

                    }


                    error_log(
                        'Hotel login failed: ' .
                        $e->getMessage()
                    );


                    $error =
                        'Login is temporarily unavailable. Please try again later.';

                }

            }

        }

    }

}


// ==========================================
// LOGIN PAGE HEADER
// ==========================================

uiHeader($adminPortal ? 'Administrator Login' : 'Guest Login', $adminPortal);

?>


<style>
.login-split {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    width: min(1120px, 100%);
    margin: 0 auto 28px;
    background: #fff;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 10px 35px #00000012;
}

.login-photo {
    position: relative;
    min-height: 570px;
    overflow: hidden;
    background: #eee3d6;
}

.login-photo>img {
    display: block;
    width: 100%;
    height: 100%;
    position: absolute;
    inset: 0;
    object-fit: cover;
}

.login-photo-caption {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    padding: 28px;
    color: #fff;
    background: linear-gradient(transparent, rgba(44,5,5,.92));
    padding-top: 84px;
    text-shadow: 0 1px 5px #0009;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.login-photo-caption strong {
    font-size: clamp(22px, 3vw, 35px);
}

.login-selected-room {
    background: #fbf4e9;
    border: 1px solid #eadcc9;
    border-radius: 12px;
    padding: 12px;
    margin: 14px 0;
    display: grid;
    gap: 5px;
}

.login-selected-room strong {
    color: #440101;
}

.login-selected-room small {
    color: #6b625b;
}

@media(max-width:700px) {
    .login-split {
        grid-template-columns: 1fr
    }

    .login-photo {
        min-height: 260px
    }

    .login-photo-caption {
        padding: 54px 18px 18px
    }
}


.login-container {

    max-width: none;

    margin: 0;

    padding: 30px;

    background: white;

    border-radius: 0;

    box-shadow: none;

}


.login-container h1 {

    color: #440101;

    text-align: center;

    margin-bottom: 10px;

}


.login-container .subtitle {

    text-align: center;

    color: #777;

    margin-bottom: 25px;

}


.login-container label {

    display: block;

    margin-bottom: 7px;

    margin-top: 18px;

    font-weight: 600;

    color: #333;

}


.login-container input {

    width: 100%;

    padding: 12px 14px;

    border: 1px solid #ddd;

    border-radius: 9px;

    font-size: 15px;

    box-sizing: border-box;

}


.login-container input:focus {

    outline: none;

    border-color: #8b0000;

    box-shadow: 0 0 0 3px rgba(139, 0, 0, 0.08);

}


.password-wrapper {

    position: relative;

}


.password-wrapper input {

    padding-right: 78px;

}


.toggle-password {

    position: absolute;

    right: 8px;

    top: 50%;

    transform: translateY(-50%);

    border: none;

    background: #f4eeee;

    color: #440101;

    padding: 7px 10px;

    border-radius: 6px;

    cursor: pointer;

    font-size: 13px;

}


.login-links {

    display: flex;

    justify-content: space-between;

    gap: 12px;

    flex-wrap: wrap;

    margin-top: 18px;

    font-size: 14px;

}


.login-links a {

    color: #8b0000;

    text-decoration: none;

    font-weight: 500;

}


.login-links a:hover {

    text-decoration: underline;

}


.login-button {

    display: block;

    width: 100%;

    margin-top: 25px;

    background: linear-gradient(135deg,
            #440101,
            #8b0000);

    color: white;

    border: none;

    border-radius: 10px;

    padding: 14px;

    font-size: 16px;

    font-weight: 600;

    cursor: pointer;

}


.login-button:hover {

    background: #650000;

}


.login-note {

    margin-top: 20px;

    text-align: center;

    color: #777;

    font-size: 13px;

}


@media (max-width: 576px) {

    .login-container {

        margin: 18px;

        padding: 22px;

    }

}
</style>


<div class="login-split">
    <?php if ($adminPortal): ?>
    <aside class="login-photo" aria-label="Hotel reception">
        <img src="image/gl-reception.webp" alt="Green Leaf Grand reception desk" loading="eager">
        <div class="login-photo-caption">
            <strong>Green Leaf Grand</strong>
            <span>Hotel management</span>
        </div>
    </aside>
    <?php else: ?>
    <aside class="login-photo" aria-label="Selected room photo">
        <img src="<?=h($selectedRoom ? glRoomPhoto($selectedRoom) : 'image/gl-suite.webp')?>"
            alt="<?=h($selectedRoom ? $selectedRoom['room_type'].' bedroom' : 'Sample bedroom image')?>"
            loading="eager">
        <div class="login-photo-caption">
            <strong><?=h($selectedRoom ? $selectedRoom['room_type'].' - '.$selectedRoom['room_number'] : 'Green Leaf Grand')?></strong>
            <span><?=h($selectedRoom ? GL_LEVELS[glLevel($selectedRoom)].' · Room '.$selectedRoom['room_number'] : 'Your comfortable stay begins here.')?></span>
        </div>
    </aside>
    <?php endif; ?>
    <section class="login-container">
        <?php if (!$adminPortal && $selectedRoom): ?>
        <div class="login-selected-room" aria-label="Your selected room">
            <span class="tag">Your selected room</span>
            <strong><?=h($selectedRoom['room_type'])?> - <?=h($selectedRoom['room_number'])?></strong>
            <span><?=h(GL_LEVELS[glLevel($selectedRoom)])?> · <?=money($selectedRoom['price_per_night'])?> / night</span>
            <small>After email OTP, continue booking this exact room.</small>
        </div>
        <?php endif; ?>


        <?php if(!$adminPortal&&glStaffPortalEnabled()):?><div class="actions" style="margin-bottom:18px"><a class="btn" aria-current="page" href="login.php">Customer</a><a class="btn muted" href="login.php?portal=staff">Staff / Manager</a></div><?php endif;?>
        <h1><?= $adminPortal ? 'Administrator Login' : 'Customer login' ?></h1>


        <p class="subtitle">

            <?= $adminPortal ? 'Authorized administrators only. Email OTP required.' : 'Sign in to Green Leaf Grand Hotel' ?>

        </p>


        <!-- ERROR MESSAGE -->

        <?php if ($error !== ''): ?>

        <div class="alert error" role="alert">

            <?= h($error) ?>

        </div>

        <?php endif; ?>


        <!-- SUCCESS MESSAGE -->

        <?php if (!$adminPortal && isset($_GET['registered'])): ?>

        <div class="alert success">

            Account created successfully.
            Please log in.

        </div>

        <?php endif; ?>


        <!-- LOGIN FORM -->

        <form method="POST"
            action="<?= $adminPortal ? 'admin_login.php' : ($selectedRoom ? h('login.php?room_id='.(int)$selectedRoom['id']) : 'login.php') ?>"
            id="loginForm">

            <?= csrfInput() ?>


            <!-- EMAIL ADDRESS -->

            <label for="email">

                <?= $adminPortal ? 'Email Address' : 'Email or phone number' ?>

            </label>


            <input type="<?= $adminPortal ? 'email' : 'text' ?>" name="email" id="email" placeholder="<?= $adminPortal ? 'Enter your email' : 'Email or 077 123 4567' ?>"  value="<?= h($email) ?>"
                autocomplete="username" maxlength="190" required>
            <?php if (!$adminPortal): ?><small>We send the login code to your registered email. For shared numbers, use your email to sign in.</small><?php endif; ?>


            <!-- PASSWORD -->

            <label for="password">

                Password

            </label>


            <div class="password-wrapper">


                <input type="password" name="password" id="password" placeholder="Enter your password"
                    autocomplete="current-password" required<?= $adminPortal ? '' : ' aria-describedby="glPasswordReady"' ?>>


                <button type="button" id="togglePassword" class="toggle-password" aria-controls="password"
                    aria-label="Show password">

                    Show

                </button>


            </div>


            <?php if (!$adminPortal): ?><p id="glPasswordReady" class="gl-password-ready" aria-live="polite">Enter your password.</p><?php endif; ?>
            <!-- FORGOT PASSWORD AND SIGNUP -->

            <div class="login-links">


                <a href="<?= $adminPortal ? 'admin_forgot_password.php' : 'forgot_password.php' ?>">

                    Forgot Password?

                </a>


                <?php if (!$adminPortal): ?>
                <a href="signup.php">Create an Account</a>
                <?php endif; ?>


            </div>


            <!-- LOGIN BUTTON -->

            <button type="submit" class="login-button" id="glSendCode" data-wait="<?=$waitSeconds?>">

                Send Email OTP

            </button>


        </form>


        <script>
        (() => {
          const button=document.getElementById('glSendCode');
          const password=document.getElementById('password');
          const hint=document.getElementById('glPasswordReady');
          function passwordReady(){
            if(!hint)return;
            const ready=password.value.length>0;
            hint.classList.toggle('ready',ready);
            hint.textContent=ready?'✓ Password entered — verified securely after submission.':'Enter your password.';
          }
          for(const event of ['input','change','focus','blur'])password.addEventListener(event,passwordReady);
          window.addEventListener('pageshow',passwordReady);
          passwordReady();
          const until=Date.now()+1000*Number(button.dataset.wait);
          let submitting=false;
          function refresh(){
            const seconds=Math.max(0,Math.ceil((until-Date.now())/1000));
            button.disabled=submitting||seconds>0;
            button.textContent=submitting?'Sending…':seconds?'Try again in '+seconds+'s':'Send Email OTP';
          }
          const timer=setInterval(()=>{refresh();if(Date.now()>=until)clearInterval(timer)},500);
          button.form.addEventListener('submit',event=>{
            if(submitting || Date.now()<until){event.preventDefault();return;}
            submitting=true;refresh();
          });
          window.addEventListener('pageshow',()=>{submitting=false;refresh()});
          refresh();
        })();
        </script>
        <p class="login-note">

            After entering your password,
            a 6-digit verification code
            will be sent to your email.

        </p>


    </section>
</div>




<?php

// ==========================================
// LOGIN PAGE FOOTER
// ==========================================

require __DIR__.'/password_visibility.php';
uiFooter();

?>
