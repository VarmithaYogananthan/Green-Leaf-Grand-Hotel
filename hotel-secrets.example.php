<?php
// Copy OUTSIDE the public web root as hotel-secrets.php; never commit real credentials.
return [
    'db_host' => '127.0.0.1', 'db_port' => 3306, 'db_name' => 'hotel_db',
    'db_user' => 'YOUR_DATABASE_USER', 'db_pass' => '',
    'base_url' => 'http://localhost/hotel',
    'jwt_secret' => '', // Generate with php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    'hotel_name' => 'Green Leaf Grand',
    // Fill with the client's verified property details. Blank fields are not published.
    'hotel_contact_address' => '', 'hotel_contact_location' => '',
    'hotel_contact_phone' => '', 'hotel_contact_landline' => '',
    'hotel_contact_email' => '', 'hotel_opening_hours' => '',
    'hotel_map_query' => '',
    'staff_portal_enabled' => false, // Staff records remain in Admin; staff/manager sign-in is paused.
    'local_payment_demo' => true, // Sandbox checkout on localhost only; false for live deployment.
    'allow_pay_at_reception' => true,
    'check_in_time' => '14:00', 'check_out_time' => '11:00', // Sri Lanka local time; set actual hotel policy.
    'mail_host' => '', 'mail_port' => 587, 'mail_user' => '', 'mail_pass' => '',
    'mail_from' => '', 'mail_from_name' => 'Green Leaf Grand',
    'mail_auth' => true, 'mail_encryption' => 'tls', 'mail_timeout' => 12,
    'payhere_merchant_id' => '', 'payhere_merchant_secret' => '', 'payhere_sandbox' => true,
    'twilio_sid' => '', 'twilio_token' => '', 'twilio_from' => '',
];
