# Green Leaf Grand — Combined Changes (Tamil / Tanglish)

Original `hotel(1).zip` + 15-minute JWT patch + Extra Activities gallery + separate Administrator Login + 8-character admin-password policy combined into this ZIP.

## Setup
1. Backup existing `C:\wamp64\www\hotel` AND MySQL database. Extract into `C:\wamp64\www\hotel-staging` first; update `base_url` in external configuration for staging (or use a staging virtual host). Do not overwrite production before testing.
2. Keep your real `hotel-secrets.php` OUTSIDE the public web directory. Set a unique random 32+ byte `jwt_secret`: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.
3. Keep MySQL `hotel_db` credentials and SMTP settings in your external secrets file. Install Composer dependencies if not installed (`composer install` in hotel folder); this ZIP does not include vendor/ or secrets.
4. The app requires the **new hms_ database schema**. Your earlier screenshots suggested hms_rooms had 0 records; legacy rooms and bookings are NOT automatically imported. Back up data, inspect actual old schema, and reconcile existing bookings before opening reservations. No schema or data migration is included here.
5. Open `http://localhost/hotel-staging/activities.php` for gallery (adjust base URL). Navbar has `Extra Activities`, `Guest Login`, `Administrator Login`. Admin portal is `admin_login.php` -> `login.php?portal=admin`; only DB role `admin` plus password plus email OTP can enter dashboard. Customers are rejected on admin portal even with correct password. No public admin signup.
6. OTP verification issues session-bound JWT expiring **exactly 900 seconds after issue**; it is checked on protected requests. No silent refresh and no separate Bearer API. Dashboard role is checked in database via requireAdmin().
7. Activity photos are external illustrative Unsplash images, NOT verified actual hotel amenities; require internet. Replace photos with authorized hotel photos and confirm offerings/prices before launch. Offline fallback uses existing hotel photo, not an activity-specific photo.
8. Existing card payment uses PayHere hosted checkout and needs real public HTTPS, PayHere credentials and actual gateway callback verification. DO NOT use the earlier demo `process_payment.php` that marks Paid without charging; it is NOT included here. Never store raw PAN, CVV or PIN. Booking holds and current payment flow require live integration testing.
9. New user signups use 8–72 printable ASCII characters plus uppercase/lowercase/digit/symbol. Reset page must match; admin CLI creator was updated to same policy. Existing accounts can still log in with their existing passwords.

## Important remaining limitations
- No live WAMP/MySQL, SMTP, SMS, payment gateway or end-to-end browser test performed here.
- External images can fail/offline and are illustrative only.
- Admin has shared login handler behind separate portal link; separate admin email OTP after password, with server-enforced role.
- Existing legacy data migration, production gateway setup, saved-card tokenization and complete cross-device session revocation are not implemented in this bundle.
