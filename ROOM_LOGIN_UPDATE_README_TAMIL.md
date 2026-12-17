# Rooms photo + selected room login update

**Important:** This ZIP is an updated STAGING package, not a drop-in live replacement. Back up `C:\wamp64\www\hotel` and export `hotel_db` first. Test separately in `C:\wamp64\www\hotel-staging`.

## What is changed
- `rooms.php`: View & book links to `login.php?room_id=<real database room ID>` for signed-out visitors.
- `login.php`: validates the selected room in `hms_rooms`, displays its image, type, number, and nightly price, and remembers `bookroom.php?id=...` in the session.
- `verify_otp.php`: retains real email OTP + JWT authentication and redirects to the selected room only after a valid OTP.
- `bookroom.php`: guests are redirected to login with their selected room retained; existing date, extras and booking handling remain intact.
- `database/04_APPLY_room_category_illustrations.sql`: optional SQL to assign nine different existing room-category SVG illustrations to the 45 rooms. Images are under `hotel/image/room-type-1.svg` through `room-type-9.svg`.

## Install
1. Backup site folder and `hotel_db`. Extract `hotel/` contents into a SEPARATE hotel-staging folder (not over your running site). Keep your private `hotel-secrets.php` outside webroot and set staging base_url / DB credentials there.
2. If schema is already installed, do NOT blindly run `database/01_install_new_database_only.sql` or re-seed rooms. To assign illustrative images, import ONLY `database/04_APPLY_room_category_illustrations.sql` into the intended `hotel_db` after confirming `room_type` matches.
3. Verify PHP CLI syntax and test `rooms.php -> login.php?room_id=<id> -> real email OTP -> bookroom.php?id=<id>` in your WAMP environment. No real OTP will send without configured SMTP.
4. To use YOUR ACTUAL bedroom photos, replace illustrations with your own legitimate room-type JPG/WebP images, then update `hms_rooms.image_path` to those real uploaded filenames. This package has no actual property-bedroom photos; do not advertise illustrations as genuine hotel photos.

## Existing limitations
50 parking inventory and preview do not yet connect an actual slot to a booking. Real QR image/scanning, dedicated food/spa booking pages, and manager role are still unfinished. Verify payment callbacks and database workflow before taking real payments. Do not store card details/CVV.

**Security:** Do NOT use the previous chat's proposed replacement login.php / verify_otp.php code with hardcoded '123456' OTP and the legacy `users` table. This update preserves the existing real OTP and `hms_users` auth workflow.
