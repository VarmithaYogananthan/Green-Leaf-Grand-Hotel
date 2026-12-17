<?php

declare(strict_types=1);

require __DIR__ . '/config.php';

if (guest()) {
    redirect('rooms.php');
}

$error = '';
$name = '';
$email = '';
$phone = '';


// ==========================================
// HANDLE REGISTRATION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $nameRaw = $_POST['name'] ?? '';
    $emailRaw = $_POST['email'] ?? '';
    $phoneRaw = $_POST['phone'] ?? '';

    $passwordRaw = $_POST['password'] ?? '';
    $confirmRaw = $_POST['confirm_password'] ?? '';

    if (
        !is_string($nameRaw) ||
        !is_string($emailRaw) ||
        !is_string($phoneRaw) ||
        !is_string($passwordRaw) ||
        !is_string($confirmRaw)
    ) {

        $error = 'Invalid form submission. Please try again.';

    } else {

        $name = trim($nameRaw);

        $email = strtolower(trim($emailRaw));

        $phone = trim($phoneRaw);

        $password = $passwordRaw;

        $confirmPassword = $confirmRaw;


        // NAME VALIDATION

        if (
            strlen($name) < 2 ||
            strlen($name) > 160
        ) {

            $error = 'Full name must contain 2–160 characters.';

        }


        // EMAIL VALIDATION

        elseif (
            strlen($email) > 190 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $error = 'Enter a valid email address.';

        }


        // PHONE VALIDATION

        elseif (
            !preg_match(
                '/\A\+[1-9][0-9]{7,14}\z/',
                $phone
            )
        ) {

            $error = 'Use an international mobile number, e.g. +94771234567.';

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
                '/\A[\x21-\x7E]+\z/',
                $password
            )
        ) {

            $error = 'Password must be 8–72 characters and include uppercase, lowercase, a number and a symbol. No spaces.';

        }


        // CONFIRM PASSWORD

        elseif (
            !hash_equals(
                $password,
                $confirmPassword
            )
        ) {

            $error = 'Password and confirm password do not match.';

        }


        // CREATE ACCOUNT

        else {

            try {

                $hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO hms_users
                     (
                        name,
                        email,
                        phone,
                        password_hash,
                        role
                     )
                     VALUES (?, ?, ?, ?, 'customer')"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $phone,
                    $hash
                ]);

                flash(
                    'Account created. Please log in and verify your email OTP.',
                    'success'
                );

                redirect('login.php');

            } catch (PDOException $e) {

                if ($e->getCode() === '23000') {

                    $error = 'This email is already registered.';

                } else {

                    error_log(
                        'Hotel signup failed: ' .
                        $e->getMessage()
                    );

                    $error = 'Could not create your account. Please try again.';

                }

            }

        }

    }

}


// ==========================================
// PAGE HEADER
// ==========================================

uiHeader('Create account');

?>


<style>

.signup-panel {
    max-width: 560px;
    margin: 32px auto;
}

.signup-panel h1 {
    margin-bottom: 8px;
    color: #440101;
}

.signup-panel label {
    display: block;
    margin: 16px 0 6px;
    font-weight: 600;
}

.signup-panel input:not([type="hidden"]) {
    display: block;
    width: 100%;
    padding: 12px;
    border: 1px solid #cfc8c3;
    border-radius: 9px;
    box-sizing: border-box;
    font: inherit;
}

.signup-panel input:focus-visible {
    outline: 2px solid #8b0000;
    outline-offset: 1px;
}

.signup-panel .password-field {
    position: relative;
}

.signup-panel .password-field input {
    padding-right: 72px;
}

.signup-panel .toggle-password {
    position: absolute;
    right: 7px;
    top: 50%;
    transform: translateY(-50%);
    width: auto;
    padding: 6px 9px;
    background: #f7f2ed;
    color: #440101;
    border: 1px solid #ddd;
    border-radius: 6px;
    cursor: pointer;
}

.signup-panel .rules {
    margin: 10px 0 16px;
    padding: 13px 17px;
    background: #faf7f4;
    border-radius: 10px;
}

.signup-panel .rules ul {
    list-style: none;
    margin: 8px 0 0;
    padding: 0;
}

.signup-panel .rules li {
    margin: 5px 0;
    font-size: .9rem;
}

.signup-panel .rules li::before {
    content: '○ ';
}

.signup-panel .rules li.valid {
    color: #137333;
}

.signup-panel .rules li.valid::before {
    content: '✓ ';
}

.signup-panel .rules li.invalid {
    color: #b3261e;
}

.signup-panel .match {
    margin: 7px 0 0;
    font-size: .9rem;
}

.signup-panel .match.valid {
    color: #137333;
}

.signup-panel .match.invalid {
    color: #b3261e;
}

.signup-panel .submit-signup {
    margin-top: 20px;
    width: 100%;
    padding: 12px;
    background: #440101;
    color: #fff;
    border: 0;
    border-radius: 9px;
    font: inherit;
    font-weight: 600;
    cursor: pointer;
}

.signup-panel .signin-link {
    text-align: center;
    margin-top: 18px;
}

</style>


<section class="panel signup-panel">

    <h1>Create guest account</h1>

    <p>Register for Green Leaf Grand Hotel.</p>


    <?php if ($error !== ''): ?>

        <div class="alert error" role="alert">

            <?= h($error) ?>

        </div>

    <?php endif; ?>


    <form method="post" id="signupForm">

        <?= csrfInput() ?>


        <!-- FULL NAME -->

        <label for="fullName">
            Full name
        </label>

        <input
            id="fullName"
            name="name"
            type="text"
            minlength="2"
            maxlength="160"
            value="<?= h($name) ?>"
            autocomplete="name"
            required
        >


        <!-- EMAIL -->

        <label for="email">
            Email address
        </label>

        <input
            id="email"
            name="email"
            type="email"
            maxlength="190"
            value="<?= h($email) ?>"
            autocomplete="email"
            required
        >


        <!-- PHONE -->

        <label for="phone">
            Phone Number (for booking updates)
        </label>

        <input
            id="phone"
            name="phone"
            type="tel"
            maxlength="16"
            pattern="\+[1-9][0-9]{7,14}"
            placeholder="+94771234567"
            title="Use international format, for example +94771234567"
            aria-describedby="phoneHelp"
            value="<?= h($phone) ?>"
            autocomplete="tel"
            required
        >


        <p id="phoneHelp" class="small">Use your own number in international format: +94 followed by the number without its first 0. SMS requires a configured provider.</p>

        <!-- PASSWORD -->

        <label for="password">
            Create password
        </label>

        <div class="password-field">

            <input
                id="password"
                name="password"
                type="password"
                minlength="8"
                maxlength="72"
                autocomplete="new-password"
                aria-describedby="passwordRules"
                required
            >

            <button
                class="toggle-password"
                type="button"
                data-target="password"
                aria-label="Show password"
            >
                Show
            </button>

        </div>


        <!-- PASSWORD RULES -->

        <div
            id="passwordRules"
            class="rules"
            aria-live="polite"
        >

            <strong>Password requirements</strong>

            <ul>

                <li id="rule-length">
                    8–72 characters
                </li>

                <li id="rule-upper">
                    At least one capital letter (A–Z)
                </li>

                <li id="rule-lower">
                    At least one small letter (a–z)
                </li>

                <li id="rule-number">
                    At least one number (0–9)
                </li>

                <li id="rule-symbol">
                    At least one special symbol (! @ # $ etc.)
                </li>

                <li id="rule-allowed">
                    No spaces or unsupported characters
                </li>

            </ul>

        </div>


        <!-- CONFIRM PASSWORD -->

        <label for="confirmPassword">
            Confirm password
        </label>

        <div class="password-field">

            <input
                id="confirmPassword"
                name="confirm_password"
                type="password"
                minlength="8"
                maxlength="72"
                autocomplete="new-password"
                required
            >

            <button
                class="toggle-password"
                type="button"
                data-target="confirmPassword"
                aria-label="Show confirm password"
            >
                Show
            </button>

        </div>

        <p
            id="passwordMatch"
            class="match"
            aria-live="polite"
        ></p>


        <!-- SUBMIT -->

        <button
            type="submit"
            class="submit-signup"
        >
            Create account
        </button>

    </form>


    <p class="signin-link">

        Already have an account?

        <a href="login.php">Log in</a>

    </p>

</section>


<script>

(() => {

    'use strict';

    const password =
        document.getElementById('password');

    const confirm =
        document.getElementById('confirmPassword');

    const match =
        document.getElementById('passwordMatch');

    const form =
        document.getElementById('signupForm');


    // PASSWORD REQUIREMENTS

    const rules = {

        'rule-length': value =>
            value.length >= 8 &&
            value.length <= 72,

        'rule-upper': value =>
            /[A-Z]/.test(value),

        'rule-lower': value =>
            /[a-z]/.test(value),

        'rule-number': value =>
            /[0-9]/.test(value),

        'rule-symbol': value =>
            /[^A-Za-z0-9\s]/.test(value),

        'rule-allowed': value =>
            /^[\x21-\x7E]+$/.test(value)

    };


    // LIVE PASSWORD VALIDATION

    function validatePassword() {

        let valid = true;

        for (
            const [id, test]
            of Object.entries(rules)
        ) {

            const ok = test(password.value);

            const item =
                document.getElementById(id);

            item.classList.toggle('valid', ok);

            item.classList.toggle('invalid', !ok);

            if (!ok) {
                valid = false;
            }

        }

        password.setCustomValidity(
            valid
                ? ''
                : 'Please meet all password requirements.'
        );

        return valid;

    }


    // CONFIRM PASSWORD

    function validateConfirmation() {

        const ok =
            confirm.value !== '' &&
            confirm.value === password.value;

        match.textContent =
            confirm.value === ''
                ? ''
                : (
                    ok
                        ? '✓ Passwords match'
                        : '✗ Passwords do not match'
                );

        match.classList.toggle('valid', ok);

        match.classList.toggle(
            'invalid',
            confirm.value !== '' && !ok
        );

        confirm.setCustomValidity(
            confirm.value === '' || ok
                ? ''
                : 'Passwords do not match.'
        );

        return ok;

    }


    // PASSWORD INPUT EVENT

    password.addEventListener(
        'input',
        () => {

            validatePassword();

            validateConfirmation();

        }
    );


    // CONFIRM PASSWORD INPUT EVENT

    confirm.addEventListener(
        'input',
        validateConfirmation
    );


    // SHOW / HIDE PASSWORD

    document.querySelectorAll(
        '.toggle-password'
    ).forEach(button => {

        button.addEventListener(
            'click',
            () => {

                const field =
                    document.getElementById(
                        button.dataset.target
                    );

                const hidden =
                    field.type === 'password';

                field.type =
                    hidden ? 'text' : 'password';

                button.textContent =
                    hidden ? 'Hide' : 'Show';

                button.setAttribute(
                    'aria-label',
                    (
                        hidden ? 'Hide' : 'Show'
                    ) + ' password'
                );

            }
        );

    });


    // FORM SUBMISSION

    form.addEventListener(
        'submit',
        event => {

            if (!validatePassword()) {

                event.preventDefault();

                password.reportValidity();

            } else if (!validateConfirmation()) {

                event.preventDefault();

                confirm.reportValidity();

            }

        }
    );


    // INITIAL VALIDATION

    validatePassword();

})();

</script>


<?php uiFooter(); ?>
