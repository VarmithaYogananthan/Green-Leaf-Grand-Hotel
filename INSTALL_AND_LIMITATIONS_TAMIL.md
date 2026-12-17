# Green Leaf Grand — Combined staging package (Tamil / Tanglish)

**இது staging package. உன் live `C:\wamp64\www\hotel`-ஐ overwrite பண்ணாதே.** முதலில் hotel folder + `hotel_db` SQL export backup எடு. `hotel/` உள்ள files-ஐ `C:\wamp64\www\hotel-staging`-ல் extract செய். வெளியேயுள்ள உன் private `C:\wamp64\hotel-secrets.php`-ஐ ZIP-ல் சேர்க்கவில்லை. அதில் DB name `hotel_db`, staging `base_url` மற்றும் JWT secret சரிபார். `composer install` தேவை (vendor not included).

`database/02_additions_existing_hotel_db.sql`-ஐ phpMyAdmin-ல் **hotel_db** select செய்து import செய்; 50 parking spaces (C01–C35, B01–B15), staff, shifts, hotel-wide reviews ஆகியவற்றை சேர்க்கும். `01_install_new_database_only.sql` என்பது **fresh test DB மட்டும்**, current hotel_db-ல் blind ஆக மறுபடியும் import செய்ய வேண்டாம். SQL existing room data delete செய்யாது.

**Photos:** உன் hotel-ன் ஒன்பது உண்மையான room photos எதுவும் upload செய்யப்படவில்லை. எனவே `image/room-type-1.svg` … `room-type-9.svg` என்பவை ஒன்பது category-க்கும் வேறு வேறு **ILLUSTRATIVE PLACEHOLDERS**, actual room photographs அல்ல. Actual hotel photographs கிடைத்த பிறகு Admin room photo uploader மூலம் ஒவ்வொரு room-க்கும் upload செய். Misleading property photos காட்டக் கூடாது.

**Rooms:** முன்னாடி 45 records G001–G045 Ground Floor என்று இருந்தன. இந்த package அவற்றின் room ID/number-ஐ auto-change செய்யாது; existing bookings இருக்கலாம். Ground Floor: Reception, Gym, Dining Hall. First Floor: 45 rooms planned. `database/03_room_floor_migration_REVIEW_FIRST.sql`-ல் preview/query + optional migration script உள்ளது; backup, FK/inventory review தேவை. Room rates sample; real rates admin confirm.

**Implemented in this package:** previous HMS room/login/OTP/30-minute hold/PayHere hosted payment code (existing, NOT reverified here), room-specific illustrated images and room review links, admin-only staff adding/service assignments/day-or-overnight shifts, hotel-wide verified checkout review, parking inventory SQL and basic reception reference lookup. Both review types require completed checkout. Staff PII only on admin-authenticated staff page.

**NOT FINISHED / NOT CLAIMED:** complete selectable parking integration into a room reservation, service-specific spa/food item/time booking, actual QR image generation/scanning, manager login/role permissions, real room photographs, real SMTP, PayHere credentials, verified production payment callback, tests against your WAMP/MySQL. Existing optional extras remain checkbox selections on bookroom.php. The reception page accepts a booking reference, NOT a QR scanner. Do not accept real bookings/payments as production-ready until these are developed and tested. Do not put card number/CVV/PIN in your code/database.

To review: `http://localhost/hotel-staging/rooms.php`, `staff_management.php` (admin login required), `reception_qr.php` (admin only).
