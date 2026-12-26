# Green Leaf Grand database

Use a new, empty MySQL 8 or MariaDB 10.6+ database. In phpMyAdmin, select the empty database and use Import twice, in this order.

1. Import [schema.sql](schema.sql) for the 22 tables, booking channels and disabled service catalogue.
2. For local demonstrations only, import [demo.sql](demo.sql) once. It adds 14 example rooms across floors 1–3 and enables seven activities with illustrative LKR prices. Ground floor reception, dining and parking appear in the sample floor guide.

Do not reimport these scripts on an existing WAMP installation. The application can create the demo ledger on first local demo payment. Website parking uses the existing reservation reference field `hms_bookings.external_reference` for bay assignment. The map excludes bookings without assigned bays.

## Verify a new demo installation

```sql
SELECT COUNT(*) AS rooms FROM hms_rooms;
SELECT COUNT(*) AS enabled_services FROM hms_services WHERE is_active = 1;
SELECT COUNT(*) AS accounts FROM hms_users;
```

Expect 14 rooms, 7 enabled services and 0 accounts before signing up. Set private database and email configuration outside the public web root as described in the project README. Run `php cli/create_admin.php` from the project folder to create an administrator, then visit `admin_login.php`. Guests register separately. The Room rates page lets administrators change selected rates for future bookings.

Keep database backups outside the repository and web root. Never commit live accounts, guest details, OTPs, password hashes, reset links, bookings, payments or private credentials.


## Upgrade an existing WAMP installation (Admin Pro)

Back up the existing database and project folder. **Do not import schema.sql or demo.sql over an existing database.** Run the additive migration from the project directory:

```powershell
& 'C:\wamp64\bin\php\php8.3.6\php.exe' greenleaf_setup_staff.php
& 'C:\wamp64\bin\php\php8.3.6\php.exe' greenleaf_setup_admin_pro.php
```

The payroll/attendance tables and separate staff login accounts table are created only when missing. Staff ID types match the installed schema. Existing reservations, guest accounts, room rates, staff, shifts and payments are retained. New installations importing schema.sql already get these tables. Only an administrator can create staff profiles, scheduled hours, payroll entries or staff login credentials. Staff can view their own records and self-report attendance punches; administrators may review and correct them. Staff login accounts are separate from customer/admin logins. No real card data is collected. A salary payment entry is a ledger record, not an outbound transfer. Never include live SQL dumps, staff personal details or payment records in Git.
