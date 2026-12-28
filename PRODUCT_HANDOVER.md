# Green Leaf Grand | Product handover

A property-management and guest reservation application for a single hotel. This build is designed for a **local demonstration** with simulated payments; it is not a certified payment or accounting system.

## Product map

| Portal | Primary workflow |
|---|---|
| Guest — `index.php` | Search stay dates, choose an available room, select extras, review itemized bill, confirm a demo booking or pay at reception, track reservations and request services. |
| Staff — `staff_login.php` | Own attendance, shifts, leave, salary history and assigned guest tasks. Staff do not gain admin access from a job title. |
| Authorized Manager | Operational front desk, reservation and service tasks within the grants configured by admin. |
| Admin — `admin_login.php` | Separate administrative session; overview, reservation calendar, front desk, rooms/activities, guest requests, staff, leave, payroll, payment records, refund/reconciliation and notification review. |

Administrator login is deliberately not linked from public guest pages.

## Install / upgrade

For WAMP, first export the **existing** hotel database and back up the full project folder. Keep `hotel-secrets.php` outside the web root. Apply the current files as one release and run the additive migrations in
[database/README.md](database/README.md); do not import the schema or demo SQL over existing customer data.
For a fresh installation, use the original schema, configure PHP and Composer as documented, optionally load the sample catalogue into an isolated demo database, and create the initial administrator with the CLI. There is no shared default password.

Run `php cli/check_release.php` using the same private configuration that the application uses. Review any reported missing table or account. It verifies configuration/database presence only; it does not send messages or perform payments.

## Client configuration

Fill `hotel_contact_address`, `hotel_contact_location`, `hotel_contact_phone`, `hotel_contact_landline`, `hotel_contact_email`, `hotel_opening_hours`, and `hotel_map_query` in the private config. Unset details stay hidden. The property title and displayed contact details share the same guest/staff/admin presentation. Replace Green Leaf Grand logos, fixed project branding and illustrative photos with licensed, verified client assets if rebranding; do not market sample photos as real rooms.

## Demo acceptance walkthrough (no money movement)

1. Guest: search a date range, select an available room, add one or more activities, review the server-calculated price, choose a demo card/wallet/bank method, and test a decline. The decline leaves the booking/balance unchanged.
2. Complete a sample payment. The room becomes reserved, a demo receipt is recorded, and actual card/cash receipts remain unchanged.
3. Admin: cancel a different sample reservation before check-in; verify one simulated refund and the room is available again. For a completed stay, confirm cancellation/refund is refused and its receipt is retained.
4. Admin: activate a sample Housekeeping staff login and assign a checked-in guest cleaning request. Staff starts/completes the work; guest sees the result. Staff submits leave; administrator approves/rejects; staff sees the decision but cannot edit it.
5. Confirm guest, staff, manager and admin permissions using separate browser windows. Try direct admin URLs without admin access. Confirm the separate sessions and deny cross-account booking access.
6. Verify date availability, small-screen layout, keyboard navigation, backup restore and server-error logs. For local notification demos use Mailpit; when testing real SMTP use only a recipient you are authorized to test.

## Before deploying to a paying customer

- Use a supported PHP/MySQL release, HTTPS, non-demo database and strong unique credentials. Run `php cli/check_release.php --production`. Configure site access, least-privilege DB and scheduled notification/hold workers.
- Back up, restore into an isolated database and document recovery. Establish retention, privacy, staff access and audit expectations with the hotel owner; protect personal information.
- Set verified reception details and actual facility/room rates. Remove illustrative data and sample user accounts from a real property.
- Leave simulated payments disabled outside localhost. Enable and independently verify real PayHere callbacks and refund handling only if the client wants real payments. Do not manually mark actual payments as successful without independent confirmation.
- Verify SMTP/SMS receipt with approved accounts, not merely provider acceptance. Never publish real credentials or card data.
- Confirm sales/support scope and ownership/licensing; provide a demonstration and sign-off on the above acceptance checklist. Do not promise availability, accounting compliance, messages, or real payment processing based on local tests.

## Existing constraints

The application uses LKR and Sri Lanka local hotel dates. Activities are booking extras, not individual time-slot bookings. It is single-property software, not a multi-property SaaS. Production security review, provider contracts, support SLAs and legal/privacy terms are separate from this code release.
