# Booking and restricted manager dashboard update

Existing WAMP installation: back up the hotel folder and MySQL database. Copy the updated project files over the existing folder (do not remove existing room photos, database data or your external hotel-secrets.php). Run once from PowerShell:

    cd C:\wamp64\www\hotel
    & 'C:\wamp64\bin\php\php8.3.6\php.exe' greenleaf_setup_admin_pro.php

The migration is additive and idempotent. It adds manager access and audit tables, extends operations audit roles, and sets the current parking catalogue price to LKR 0. It does not rewrite historical reservation invoices or payment records.

* Rooms: select check-in/check-out, check live availability and book an available room. Admin and customer sessions use separate cookies. Room bookings always use the customer account, and reception bookings remain in the operations dashboard. Both accounts may use separate tabs of the same browser. Customer login retains the room and dates through verification.
* Parking: choose the free parking activity during the reservation to reserve a suitable bay. The room bill does not increase for parking. Availability is still enforced.
* Swimming pool: Rooms and Extra Activities display the pool even if online booking is disabled. The existing illustrative floor plan places it on Third floor, Pool terrace; edit stay-guide.php if the real location differs.
* Shared login: http://localhost/hotel/login.php — Customer or Staff / Manager. Admin login is separate at http://localhost/hotel/admin_login.php with its own OTP and logout. Customer and staff share the public login; staff password policies remain unchanged.
* Manager: Admin > Staff details > Manage login. Ensure the staff profile is assigned to Management and the login is enabled. Click Grant manager access. Existing demo manager accounts can be granted using Set up demo Manager login (without resetting existing passwords or reviving revoked access). Staff ID GL-SAMPLE-001 is the sample manager. First-time staff passwords must be changed before entering the dashboard.
* Managers use a restricted management dashboard for rooms, reservations, reception, leave, complaints and staff work. Salary ledgers, payment records/processing, refunds and login changes are administrator-only. Managers cannot approve their own leave or cancel reservations with payment records. They can view their own personal salary in the separate staff self-service portal.
