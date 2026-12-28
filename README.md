# Green Leaf Grand — Hotel Management System

PHP 8.1+ / MariaDB or MySQL hotel reservation project. Includes a room catalog, guest/admin login with email OTP, three-step booking flow, temporary room holds, service selections, booking details, administration, staff shifts and completed-stay reviews.

See the [product handover, demo acceptance and deployment checklist](PRODUCT_HANDOVER.md). Public reception information is configured once in the private settings; sample contact links are no longer published. Payment demonstrations remain local and never move real money.

See the [database setup and verification guide](database/README.md) for a clean install. The optional demo contains 14 sample rooms and seven activities, with no guest accounts. Existing installations should keep their data.

## Quick start (Docker Desktop)

1. Copy .env.example to .env and generate a random JWT secret of at least 32 characters. Example: `openssl rand -hex 32` (or use the PHP command below).
2. Run `docker compose up --build -d` in this directory. The fresh database automatically loads **illustrative demo data**.
3. Open **http://localhost:8080**. Register a customer via Guest Login / Create an Account.
4. Open **http://localhost:8025** to read the local Mailpit email OTP. No real email is sent; this is a local test inbox.
5. Create an admin with `docker compose exec hotel php cli/create_admin.php`. Choose your own credentials; use Admin Login and retrieve the OTP from Mailpit.
6. Browse rooms → Book → Continue to booking → dates → select any activities → review → 30-minute hold → choose payment. View the reservation under My Bookings.

Stop using `docker compose down` (database persists). Do not remove the volume unless you intentionally want to erase all local records.

## WAMP / XAMPP

1. Extract project to the Apache web folder (e.g. `C:\wamp64\www\hotel`).
2. Enable PHP PDO MySQL and cURL; install PHP 8.1+ and Composer. Run `composer install`.
3. Create a **new empty** database (e.g. hotel_db). Import `database/schema.sql` with phpMyAdmin; optionally import `database/demo.sql` for sample room/service data. Do not import into a live or previously installed hotel database without a verified migration and backup.
4. Copy `hotel-secrets.example.php` outside Apache's document root as `hotel-secrets.php`. Set actual DB credentials, base URL, mail and JWT secret. Generate a fresh secret: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.
5. Configure SMTP (or a local SMTP catcher such as Mailpit: set host to 127.0.0.1, port 1025, mail_from to a test address, mail_auth to false, mail_encryption to none). Keep credentials outside Git. For real mail use authenticated TLS.
6. Run `php cli/create_admin.php` in the project folder to create your admin. If config discovery differs in your folder layout, set HOTEL_CONFIG_PATH to the absolute private config file.
7. Open `http://localhost/hotel/`.

PHP built-in local server: `php -S 127.0.0.1:8080 router.php` after configuring the database. Use the included router so project metadata and SQL are not publicly accessible.

## Testing

`php tests/domain_test.php` checks date validation, pricing, JWT and payment disposition. `php tests/db_test.php` checks hold creation, overlap rejection and expiration; run only against a disposable test database with demo data. CI runs PHP lint, both suites and HTTP page smoke checks.

## Important limitations

- Sample room images, names, rates and contact information are illustrative. Verify them before representing a real hotel.
- Local email uses a test inbox; production needs real SMTP. SMS requires Twilio credentials.
- Real card payments require a configured, public HTTPS PayHere merchant and verified server callbacks. An online hold is not paid or confirmed until a verified callback. Customers may explicitly confirm an unpaid reservation with pay-at-reception when enabled. No demo payment can mark a real reservation paid.
- Parking is a selectable extra, not an allocated parking bay; food/spa/gym are extra services rather than individual time-slot reservations. Reception lookup uses a booking reference, not a generated QR.
- Older legacy data and bookings are not automatically migrated. The SQL schema is for fresh installs only. Older Tamil notes describe the historical package; follow this README for current setup.


## Troubleshooting email (WAMP / Windows)

If SMTP reports an SSL handshake timeout, first test TCP connectivity in PowerShell:

```powershell
Test-NetConnection smtp.gmail.com -Port 587
Test-NetConnection smtp.gmail.com -Port 465
```

These checks are for Gmail SMTP and only test TCP reachability, not TLS or authentication. For a Gmail sender with a valid App Password, use SMTP port 587 with `mail_encryption` set to `tls`, or port 465 with `mail_encryption` set to `ssl`. Keep your actual credentials in the private configuration outside the web root. Never disable TLS certificate verification. A different network may help if the connection is blocked.

The application uses a bounded SMTP connection/command timeout and logs a delivery result to `hms_notifications`; a generic password-reset response intentionally does not disclose whether an account exists. If sending fails, inspect the latest notification entry and server error log. A stalled system TLS operation may still last longer than a configured per-operation timeout. Do not increase the PHP execution limit to mask SMTP connectivity problems.

```sql
SELECT event_name,status,error_detail,created_at
FROM hms_notifications
WHERE event_name='password_reset'
ORDER BY id DESC LIMIT 5;
```

Web error display is disabled to avoid exposing passwords and reset links in stack traces. Check the private PHP error log instead. If a reset link was exposed, invalidate existing pending reset tokens for the affected account before sending a new one.


## Reservation, payment and notification update

- Choose multiple active activities on one page; clear/skip or go back before review. The server recalculates prices using nightly/per-booking rates. Existing databases do not need destructive reimport: administrators can add a missing activity (e.g. code **pool**, name **Swimming Pool**), set real pricing and enable it. The schema seeds a disabled pool and the optional demo enables it.
- Online and card choices use PayHere hosted checkout; the customer chooses an available method at PayHere. The gateway requires valid merchant credentials, public HTTPS, verified callback and sandbox/live configuration. No card data is collected by this app. Cash/pay-at-reception confirms an **unpaid** reservation; reception records money actually received at checkout. Disable this policy with private config `allow_pay_at_reception => false` (or `HOTEL_ALLOW_PAY_AT_RECEPTION=false`).
- Administrators may cancel unused held/confirmed reservations; customers cannot independently cancel or refund them; the room is released, final payable bill is zero, and actual prepayments are placed in the refund queue. Refunds must be performed at PayHere/reception and marked complete with the actual reference. Checked-in, checkout-pending and completed stays cannot be cancelled. Delayed or duplicate provider payments are reconciled separately.
- Booking confirmation, cancellation and completed checkout send the itemized bill, room, booking/confirmation timestamps and stay dates to the guest email and SMS via Twilio. Check-in/out times default to 14:00/11:00 Sri Lanka time; adjust private `check_in_time` and `check_out_time` to actual hotel policy. Neither SMTP acceptance nor Twilio acceptance proves inbox/handset delivery. Docker Mailpit is local only; for Gmail use your authenticated mailbox or verified sender alias and a real App Password. Check the provider activity/bounce logs using the message ID/SMS SID shown under Admin → Recent notification attempts. Admin can retry missing/failed channels independently or explicitly resend both (which may duplicate a message). Keep all credentials private.
- New lifecycle tests cover multi-activity pricing, unpaid confirmation, released rooms, prepayment refund request, and cancellation protection for stayed/completed bookings. CI uses Xdebug for measured **core line coverage** (domain.php, jwt.php, lib.php only), merges test runs and uploads the report; not whole-app coverage.


## Delivery diagnostics and recovery

Run from the project folder with your **private** configuration in place. For WAMP, use the installed PHP executable (set the correct path/version in Windows Terminal) and run:

```sh
php cli/check_integrations.php
php cli/check_integrations.php --email=your-own-test-recipient@example.com
php cli/check_integrations.php --sms=+94770000000
php cli/retry_notifications.php
```

Supply only an email or phone that you are authorized to test. Without the optional flags, the diagnostic command does not transmit anything; it reports configuration presence, not live delivery. Never paste passwords, merchant secrets, or Twilio tokens into public logs or GitHub. Check *your actual* inbox/spam or handset after a test; provider acceptance alone is not proof of final delivery. For SMTP credentials use the authenticated mailbox or a verified sender alias. For Twilio activate an authorized sender/recipient and check provider delivery status independently.

Schedule `php cli/retry_notifications.php` every 15 minutes from Windows Task Scheduler or a hosting scheduler. Run it from the project folder with the same private config used by the website. The worker recovers missing/failed current-state notifications from the last seven days, with up to three logged attempts per channel (including the initial attempt), 15-minute cooldown and a per-run cap. Accepted channels are skipped; stale confirmation notices are never sent after cancellation. Manual retry/resend is available under Admin for older or exhausted bookings. Like any SMTP/SMS retry after a crash, provider acceptance followed by a DB logging failure may cause a duplicate. No database schema change/re-import is needed.

Verified late payments for cancelled or expired bookings automatically create a pending refund request without restoring the room or claiming money has been returned. Staff must perform and verify the refund using the payment provider, then record the actual reference. Chargebacks (including late receipts) block refund recording and are flagged for separate review; do not issue a second payment for disputed funds. CI uses fake merchant IDs for signed callback tests and a real **local** Mailpit SMTP test inbox, not live PayHere, Gmail or Twilio. The coverage report includes these integration tests.

## Admin Pro: staff, attendance, payroll and search

- Admin dashboard includes a responsive sidebar that opens only the selected screen (Overview by default), remembers the selected screen in the URL, returns to the relevant screen after saving, and provides section filters and database-wide search (bookings, rooms, guests, staff, shifts, attendance, salary and payment records).
- For a localhost project demonstration, open Staff details and click **Add 10 sample staff** once. This adds fictional profiles, department assignments, scheduled shifts and illustrative LKR salaries; repeat clicks preserve existing data. Sample staff have distinct IDs and cannot receive actual salary records. No real phone numbers, payroll payments, attendance entries or login accounts are generated.
- Add/edit staff and set default monthly salary and scheduled start/end times. Record actual attendance by date; an overnight finish is supported.
- Select a month and record a partial/full salary payout after verifying its external receipt. The remaining salary and recorded monthly hotel-income subtotal update automatically. Amounts use integer cents, a locked monthly obligation, a staff row lock and unique receipt/request keys to prevent overpayment or duplicate submissions. No outbound transfer is performed; card/bank/cash are recorded methods.
- Local sandbox demo card payments are separately accounted for and cannot reduce actual salary or revenue. No card number, CVV or PIN is collected. For real guest card payments, PayHere hosted checkout is unchanged.
- For an existing install, run the additive migration documented in [database/README.md](database/README.md). Do not reimport the database or change private SMTP/PayHere config. Payroll uses locally selected months and Sri Lanka time for attendance/display; actual cashflow subtotal uses payout recording dates and is not full accounting.


## Staff self-service portal

1. For existing installations, back up the database and run the additive `greenleaf_setup_admin_pro.php` migration again. Fresh imports already contain the staff accounts table.
2. Sign in as an administrator, open **Staff details → Manage login**, and enable the selected active staff member. A unique temporary password appears once; share it privately. Staff ID is the login name. Reset/disable revokes previous staff sessions. No default password or automatic staff accounts are created.
3. Open `staff_login.php` in a different/private browser window. Staff must change the temporary password before viewing their dashboard. The separate portal exposes only that employee's own profile, assigned shifts, attendance and salary history. Staff are not customer/admin users and cannot manage other staff, bookings or payouts.
4. Staff use server-time check-in/out (Sri Lanka local time, one attendance record per arrival date, overnight within 24 hours). Administrators see and can correct self-reported records; the clock is not physical presence verification. A `recorded_by` value of 0 identifies the last self-reported update; other values identify admin entries.
5. Staff salary is read-only; demo and actual balances are separated. The sample roster supports demo card payouts only.

Staff login uses password hashes, per-account and per-session login attempt limits, session regeneration, CSRF checks, and revocation on password reset/disable. Sessions have a 30-minute idle and 8-hour absolute timeout. Staff portal passwords require HTTPS except for configured localhost. Staff password recovery is administrator-managed (not the public email OTP flow). For public deployment use HTTPS and review/configure the web-server and operational security controls.

### Hotel operations (staff leave and guest services)

For an existing WAMP installation, back up the database and copy the updated PHP/CSS files first. Run `php greenleaf_setup_admin_pro.php` from the hotel directory. The migration is additive and safe to rerun; do not reimport the fresh schema over an existing database.

- Staff portal: **My leave** (apply, withdraw pending applications, view admin approval/rejection), **My work** (assigned requests, start work, record completion). Admin remains responsible for adjusting conflicting shifts. Approved leave for today requires open work to be reassigned or closed; leave does not automatically change salary.
- Customer: **Guest services** or the reservation details page. Checked-in guests can request cleaning, maintenance, room service or other assistance; eligible reservations can submit complaints. Requests are saved and show a progress history. One open request per booking and type; pending requests can be cancelled. Service submissions do not add charges.
- Admin: **Staff leave approvals**, **Guest requests & complaints**. Search by names, codes, requests, rooms, booking references, statuses and dates. Prioritize, assign/reassign an active enabled employee, track, acknowledge complaints privately, resolve/reject with a response or reopen. Housekeeping, maintenance and food tasks require the corresponding staff department. Assignment excludes staff on approved leave today. Work status after checkout requires admin review. No guest contact details are exposed to staff.
- Staff accounts must be enabled by admin before assignments. Staff use their own password-protected portal. No new email/OTP, automatic pay deductions or real payment transfers are introduced.


### Quick demo manager setup

In local demo mode, sign in as administrator and open **Staff details → Set up demo Manager login**. It creates only the fictional GL-SAMPLE-001 Hotel Manager profile if absent (Management, LKR 95,000 sample salary, 09:00–17:00), then creates a random temporary staff password if there is no account yet. Copy it privately and open Staff Login in a private browser window. The staff member must set a private password at the first login. Repeat setup never changes a profile, existing password, paid salary, shift, or disabled account. To re-enable/reset an existing account, use the explicit Manage staff login controls. New actual staff can use **Add staff & manage login** after entering their own details.

The Hotel Manager is a normal staff user, not an administrator. Leave approvals, complaints, roster and payroll management remain restricted to the administrator.
