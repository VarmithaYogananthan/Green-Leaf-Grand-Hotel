<?php

declare(strict_types=1);

/**
 * Green Leaf Grand Hotel: embossed six-box EMAIL OTP verification.
 * Requires the existing config.php/lib.php helpers and hms_users,
 * hms_otps and hms_notifications tables. Does not change password rules.
 */
require __DIR__ . '/config.php';
require_once __DIR__.'/otp-status.php';

if ($alreadySignedIn = guest()) {
    redirect(postLoginDestination($alreadySignedIn));
}

$staffOtp = defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION;
$loginPage = $staffOtp ? 'admin_login.php' : 'login.php';
$otpPage = $staffOtp ? 'admin_verify_otp.php' : 'verify_otp.php';
if(($_SESSION['otp_portal']??'')!==($staffOtp?'admin':'customer')){unset($_SESSION['otp_user_id'],$_SESSION['otp_portal'],$_SESSION['gl_otp_id']);redirect($loginPage);}
$userId = (int) ($_SESSION['otp_user_id'] ?? 0);
if ($userId < 1) {
    redirect($loginPage);
}

$error = '';
$success = '';

// Use the actual email address, not the phone-number example in the reference image.
$stmt = $pdo->prepare('SELECT id, email, role FROM hms_users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user || $user['role']!==($staffOtp?'admin':'customer')) {
    unset($_SESSION['otp_user_id'], $_SESSION['otp_portal'], $_SESSION['gl_otp_id']);
    redirect($loginPage);
}

$email = (string) $user['email'];
$at = strrpos($email, '@');
$localPart = $at === false ? $email : substr($email, 0, $at);
$domainPart = $at === false ? '' : substr($email, $at);
$maskedEmail = substr($localPart, 0, min(2, strlen($localPart)))
    . str_repeat('*', max(3, strlen($localPart) - 2))
    . $domainPart;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = $_POST['action'] ?? 'verify';
    if (!is_string($action)) {
        $action = '';
    }

    if ($action === 'verify') {
        // The six visible inputs are combined into the existing "code" field.
        $rawCode = $_POST['code'] ?? '';
        if ($rawCode === '' && isset($_POST['code_fallback'])) {
            $rawCode = $_POST['code_fallback'];
        }
        $code = is_string($rawCode) ? trim($rawCode) : '';

        if (!preg_match('/\A[0-9]{6}\z/D', $code)) {
            $error = 'Enter the complete 6-digit code.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'SELECT id, code_hash, attempts, expires_at,
                            (expires_at > UTC_TIMESTAMP()) AS is_unexpired
                       FROM hms_otps
                      WHERE user_id = ? AND used_at IS NULL
                   ORDER BY id DESC LIMIT 1 FOR UPDATE'
                );
                $stmt->execute([$userId]);
                $otp = $stmt->fetch();

                if (!$otp || !(bool) $otp['is_unexpired']
                    || (int) $otp['attempts'] >= 5) {
                    $error = 'This code has expired or reached its attempt limit. Request another code.';
                    $pdo->commit();
                } elseif (!password_verify($code, (string) $otp['code_hash'])) {
                    // After the fifth incorrect attempt the code is no longer usable.
                    $pdo->prepare(
                        'UPDATE hms_otps
                            SET attempts = attempts + 1,
                                used_at = CASE WHEN attempts + 1 >= 5
                                    THEN UTC_TIMESTAMP() ELSE used_at END
                          WHERE id = ?'
                    )->execute([(int) $otp['id']]);
                    $pdo->commit();
                    $error = 'Incorrect code. Check your email and try again.';
                } else {
                    $pdo->prepare(
                        'UPDATE hms_otps SET used_at = UTC_TIMESTAMP()
                          WHERE user_id = ? AND used_at IS NULL'
                    )->execute([$userId]);

                    // Role is retrieved from the database, never from form fields.
                    $stmt = $pdo->prepare('SELECT id, role FROM hms_users WHERE id = ? LIMIT 1');
                    $stmt->execute([$userId]);
                    $verifiedUser = $stmt->fetch();
                    if (!$verifiedUser) {
                        throw new RuntimeException('Customer account no longer exists.');
                    }
                    $expectedRole = $staffOtp ? 'admin' : 'customer';
                    if ($verifiedUser['role'] !== $expectedRole) {
                        throw new RuntimeException('Login portal role mismatch.');
                    }
                    // Validate JWT configuration before consuming OTP.
                    $jwt = hotelJwtIssue((int) $verifiedUser['id'], (string) $verifiedUser['role']);

                    $pdo->commit();
                    session_regenerate_id(true);
                    unset($_SESSION['otp_user_id'], $_SESSION['otp_portal'], $_SESSION['gl_otp_id']);
                    unset($_SESSION['gl_staff_auth']);
                    $_SESSION['auth_jwt'] = $jwt;
                    $_SESSION['user_id'] = (int) $verifiedUser['id'];
                    $_SESSION['role'] = (string) $verifiedUser['role'];
                    if ($expectedRole==='admin') glAdminSessionBegin();
                    redirect(postLoginDestination($verifiedUser));
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Hotel OTP verification error: ' . $e->getMessage());
                $error = 'Unable to verify your code right now. Try again.';
            }
        }
    } elseif ($action === 'resend') {
        try {
            // Serialize code generation per user and enforce cooldown on the server.
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id, email FROM hms_users WHERE id = ? FOR UPDATE');
            $lock->execute([$userId]);
            $lockedUser = $lock->fetch();
            if (!$lockedUser) {
                throw new RuntimeException('Customer account no longer exists.');
            }

            $stmt = $pdo->prepare(
                'SELECT (created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 60 SECOND))
                   FROM hms_otps
                  WHERE user_id = ? ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([$userId]);
            $lastIssued = $stmt->fetchColumn();

            if ($lastIssued && (bool) $lastIssued) {
                $pdo->rollBack();
                $error = 'Please wait for the resend countdown.';
            } else {
                $pdo->prepare(
                    'UPDATE hms_otps SET used_at = UTC_TIMESTAMP()
                      WHERE user_id = ? AND used_at IS NULL'
                )->execute([$userId]);

                $newCode = (string) random_int(100000, 999999);
                $stmt = $pdo->prepare(
                    'INSERT INTO hms_otps (user_id, code_hash, attempts, expires_at, created_at)
                     VALUES (?, ?, 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), UTC_TIMESTAMP())'
                );
                $stmt->execute([$userId, password_hash($newCode, PASSWORD_DEFAULT)]);
                $otpId = (int) $pdo->lastInsertId();
                $pdo->commit();

                $sent = sendEmail(
                    (string) $lockedUser['email'],
                    'Green Leaf Grand - Login OTP',
                    "Your Green Leaf Grand login code is: {$newCode}\n\n"
                        . "It expires in 10 minutes. Do not share this code.",
                    null,
                    'otp'
                );

                if ($sent) {
                    $_SESSION['gl_otp_id']=$otpId;
                    $success = 'A new verification code has been sent to your email.';
                } else {
                    $pdo->prepare(
                        'UPDATE hms_otps SET used_at = UTC_TIMESTAMP() WHERE id = ?'
                    )->execute([$otpId]);
                    $error = glDeliveryHint($pdo,(string)$lockedUser['email']);
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Hotel OTP resend error: ' . $e->getMessage());
            $error = 'Unable to resend the code right now. Try again.';
        }
    } else {
        $error = 'Unknown request. Refresh this page.';
    }
}

// Remaining cooldown is informational; the server also enforces it above.
$current=glLatestChallenge($pdo,$userId);
$resendWait=(int)$current['remaining'];

uiHeader('Verify OTP', $staffOtp);
?>

<style>
/* All styles are scoped so the hotel's existing CSS remains intact. */
.gl-otp-stage {
    position: relative;
    isolation: isolate;
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 600px;
    padding: 44px 14px;
    overflow: hidden;
    background: radial-gradient(circle at 7% 10%, #c7e8fa 0, transparent 38%),
                radial-gradient(circle at 92% 87%, #e1cffc 0, transparent 42%),
                #edf2fa;
    border-radius: 24px;
}
.gl-otp-card {
    width: min(100%, 490px);
    box-sizing: border-box;
    padding: 36px 37px 39px;
    color: #263342;
    text-align: center;
    background: #eef2f9;
    border: 1px solid rgba(255,255,255,.87);
    border-radius: 29px;
    box-shadow: 17px 19px 29px #b8c2d5,
                -16px -16px 28px rgba(255,255,255,.94),
                inset 1px 1px 2px #ffffff;
}
.gl-otp-icon {
    display: grid;
    place-items: center;
    width: 86px;
    height: 86px;
    margin: 0 auto 27px;
    border-radius: 50%;
    font-size: 36px;
    background: #eef2f9;
    box-shadow: inset 6px 6px 12px #c8d0df,
                inset -6px -6px 12px #ffffff;
}
.gl-otp-card h1 {
    margin: 0 0 12px;
    color: #263342;
    font-size: clamp(1.6rem, 4vw, 2rem);
    letter-spacing: -.025em;
    line-height: 1.25;
}
.gl-otp-description {
    margin: 0 0 29px;
    color: #606a7b;
    font-size: .95rem;
    line-height: 1.6;
}
.gl-otp-email {
    display: block;
    margin-top: 3px;
    color: #37475f;
    font-weight: 700;
    overflow-wrap: anywhere;
}
.gl-otp-digits {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: clamp(5px, 1.4vw, 11px);
    margin: 0 0 26px;
}
.gl-otp-digits input {
    display: block;
    width: 100%;
    height: clamp(48px, 9vw, 62px);
    min-width: 0;
    box-sizing: border-box;
    padding: 0;
    border: 1px solid #e2e8f3;
    border-radius: 13px;
    outline: none;
    background: #f0f4fb;
    color: #273444;
    text-align: center;
    font: 700 clamp(1.3rem, 4vw, 1.65rem)/1 system-ui, sans-serif;
    box-shadow: inset 4px 4px 7px #cbd3e1,
                inset -4px -4px 7px #ffffff;
    transition: box-shadow .2s, border-color .2s;
}
.gl-otp-digits input:focus {
    border-color: #8ecde9;
    box-shadow: inset 3px 3px 6px #cbd3e1,
                inset -3px -3px 7px #ffffff,
                0 0 0 3px rgba(117,206,238,.25);
}
.gl-otp-verify {
    display: block;
    width: 100%;
    min-height: 57px;
    border: 1px solid rgba(255,255,255,.72);
    border-radius: 14px;
    background: #edf2fa;
    color: #273444;
    font: 800 .95rem/1.2 system-ui, sans-serif;
    letter-spacing: .09em;
    cursor: pointer;
    box-shadow: 7px 8px 14px #c4ccda,
                -7px -7px 14px #ffffff;
    transition: transform .15s, box-shadow .15s;
}
.gl-otp-verify:hover { transform: translateY(-1px); }
.gl-otp-verify:active {
    transform: translateY(1px);
    box-shadow: inset 4px 4px 8px #cbd3e1,
                inset -4px -4px 8px #ffffff;
}
.gl-otp-resend {
    display: block;
    margin: 23px auto 12px;
    padding: 8px 12px;
    border: 0;
    background: transparent;
    color: #1687b1;
    font: 700 .84rem/1.4 system-ui, sans-serif;
    letter-spacing: .04em;
    cursor: pointer;
}
.gl-otp-resend:disabled { opacity: .55; cursor: not-allowed; }
.gl-otp-back { display: inline-block; margin-top: 8px; color: #60758a; font-size: .85rem; }
.gl-otp-note { margin: 17px 0 0; color: #66758a; font-size: .8rem; }
.gl-otp-card .alert { text-align: left; margin-bottom: 17px; }
.gl-otp-nojs { margin-bottom: 12px; }
.gl-otp-nojs input { width: 100%; padding: 10px; }
@media (max-width: 520px) {
    .gl-otp-stage { padding: 25px 10px; min-height: 500px; }
    .gl-otp-card { padding: 29px 17px 30px; border-radius: 23px; }
    .gl-otp-icon { width: 75px; height: 75px; margin-bottom: 23px; }
}
@media (prefers-reduced-motion: reduce) {
    .gl-otp-digits input, .gl-otp-verify { transition: none; }
}
</style>

<section class="gl-otp-stage" aria-labelledby="glOtpTitle">
    <div class="gl-otp-card">
        <div class="gl-otp-icon" aria-hidden="true">🔐</div>
        <h1 id="glOtpTitle">Verify Your OTP</h1>
        <p class="gl-otp-description">
            <?= $current['usable'] ? 'Enter the latest 6-digit code sent to' : 'Request a new code for' ?>
            <span class="gl-otp-email"><?= h($maskedEmail) ?></span>
        </p>

        <?php if ($error !== ''): ?>
            <div class="alert error" role="alert"><?= h($error) ?></div>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <div class="alert success" role="status"><?= h($success) ?></div>
        <?php endif; ?>

        <form method="post" id="glOtpVerifyForm" action="<?=h($otpPage)?>">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="verify">
            <input type="hidden" name="code" id="glOtpCombined" value="">
            <div class="gl-otp-digits" role="group" aria-label="6-digit email verification code">
                <?php for ($i = 1; $i <= 6; $i++): ?>
                    <input
                        class="gl-otp-digit"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        maxlength="6"
                        aria-label="Digit <?= $i ?> of 6"
                        <?= $i === 1 ? 'autocomplete="one-time-code"' : 'autocomplete="off"' ?>
                        <?= $i === 1 ? 'autofocus' : '' ?>
                    >
                <?php endfor; ?>
            </div>
            <noscript>
                <div class="gl-otp-nojs">
                    <label for="glOtpFallback">Enter 6-digit code</label>
                    <input id="glOtpFallback" name="code_fallback" inputmode="numeric"
                           pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">
                </div>
            </noscript>
            <button type="submit" class="gl-otp-verify">VERIFY OTP</button>
        </form>

        <form method="post" action="<?=h($otpPage)?>" id="glOtpResendForm">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="resend">
            <button class="gl-otp-resend" type="submit" id="glOtpResend"
                    data-wait="<?= (int) $resendWait ?>"
                    <?= $resendWait > 0 ? 'disabled' : '' ?>>
                <?= $resendWait > 0 ? 'RESEND OTP (' . (int) $resendWait . 's)' : 'RESEND OTP' ?>
            </button>
        </form>
        <p class="gl-otp-note">Enter or paste all six digits to verify automatically. Code valid for 10 minutes · Maximum 5 attempts.</p>
        <a class="gl-otp-back" href="<?= $loginPage ?>">← Back to login</a>
    </div>
</section>

<script>
(() => {
    'use strict';

    const boxes = [...document.querySelectorAll('.gl-otp-digit')];
    const combined = document.getElementById('glOtpCombined');
    const form = document.getElementById('glOtpVerifyForm');
    const resend = document.getElementById('glOtpResend');

    const verify = form.querySelector('button[type="submit"]');
    let submitting = false;
    let pending;
    const sync = () => {
        combined.value = boxes.map(box => box.value).join('');
    };
    const ready = () => {
        clearTimeout(pending);
        boxes.forEach(box => box.setCustomValidity(''));
        sync();
        if (!submitting && /^\d{6}$/.test(combined.value)) {
            pending = setTimeout(() => {
                if (!submitting && /^\d{6}$/.test(combined.value)) form.requestSubmit();
            }, 180);
        }
    };
    const fillFrom = (index, text) => {
        const digits = text.replace(/\D/g, '');
        if (!digits || digits.length > 6 || submitting) return;
        if (digits.length === 6) index = 0;
        if (digits.length > 6 - index) return;
        for (let i = 0; i < digits.length; i++) boxes[index + i].value = digits[i];
        const next = boxes[Math.min(index + digits.length, 5)];
        next.focus();
        next.select();
        ready();
    };
    boxes.forEach((box, index) => {
        box.addEventListener('input', () => {
            const digits = box.value.replace(/\D/g, '');
            box.value = '';
            if (digits) fillFrom(index, digits);
            else ready();
        });
        box.addEventListener('paste', event => {
            const pasted = event.clipboardData?.getData('text') ?? '';
            if (!pasted) return;
            event.preventDefault();
            fillFrom(index, pasted);
        });
        box.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !box.value && index > 0) {
                boxes[index - 1].value = '';
                boxes[index - 1].focus();
                ready();
            } else if (event.key === 'ArrowLeft' && index > 0) {
                event.preventDefault();
                boxes[index - 1].focus();
            } else if (event.key === 'ArrowRight' && index < 5) {
                event.preventDefault();
                boxes[index + 1].focus();
            }
        });
    });

    form.addEventListener('submit', event => {
        clearTimeout(pending);
        if (submitting) { event.preventDefault(); return; }
        sync();
        if (!/^\d{6}$/.test(combined.value)) {
            event.preventDefault();
            const nextEmpty = boxes.find(box => !box.value) ?? boxes[0];
            nextEmpty.focus();
            nextEmpty.setCustomValidity('Enter all six digits.');
            nextEmpty.reportValidity();
            return;
        }
        submitting = true;
        verify.disabled = true;
        verify.textContent = 'VERIFYING…';
        boxes.forEach(box => box.readOnly = true);
    });
    document.getElementById('glOtpResendForm').addEventListener('submit', event => {
        clearTimeout(pending);
        if (submitting) event.preventDefault();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            submitting = false;
            verify.disabled = false;
            verify.textContent = 'VERIFY OTP';
            boxes.forEach(box => { box.value = ''; box.readOnly = false; });
            ready();
        }
    });

    let seconds = Number(resend.dataset.wait || 0);
    if (seconds > 0) {
        const tick = () => {
            seconds = Math.max(0, seconds - 1);
            resend.disabled = seconds > 0;
            resend.textContent = seconds > 0 ? `RESEND OTP (${seconds}s)` : 'RESEND OTP';
            if (seconds === 0) clearInterval(timer);
        };
        const timer = setInterval(tick, 1000);
    }
})();
</script>

<?php uiFooter(); ?>
