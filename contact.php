<?php
require __DIR__.'/config.php';
// Optional configuration: add verified contact details to C:\wamp64\hotel-secrets.php.
$address = trim((string)cfg('hotel_contact_address', 'No. 25, Hospital Road, Jaffna 40000, Sri Lanka'));
$phone = trim((string)cfg('hotel_contact_phone', '+94 77 123 4567'));
$email = trim((string)cfg('hotel_contact_email', 'greenleafgrand@gmail.com'));
$landline = trim((string)cfg('hotel_contact_landline', '021 234 5678'));
$website = trim((string)cfg('hotel_contact_website', 'www.greenleafgrand.example.com'));
$openingHours = trim((string)cfg('hotel_opening_hours', '24/7'));
$mapQuery = trim((string)cfg('hotel_map_query', ''));
$hasLocation = $mapQuery !== '';
// Until the owner enters a verified address, the map shows Sri Lanka only.
// Never represent this country-wide map as the hotel's actual pin.
$mapUrl = 'https://www.google.com/maps?q='.rawurlencode($hasLocation ? $mapQuery : 'Jaffna, Sri Lanka').'&output=embed';
$mapLink = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($hasLocation ? $mapQuery : 'Jaffna, Sri Lanka');
uiHeader('Contact Us');
?>
<section class="contact-heading"><span class="tag">Green Leaf Grand</span><h1>Contact Us</h1><p>Questions about rooms, reservations or extra activities? Get in touch with reception.</p></section>
<div class="contact-layout">
  <section class="panel contact-details">
    <h2>Green Leaf Grand — Hotel reception</h2>
    <p><strong>Address</strong><br><?= h($address) ?></p>
    <p><strong>Location</strong><br>Jaffna, Sri Lanka</p>
    <p><strong>Mobile</strong><br><a href="tel:<?= h(preg_replace('/[^+0-9]/', '', $phone)) ?>"><?= h($phone) ?></a></p>
    <p><strong>Landline</strong><br><a href="tel:<?= h(preg_replace('/[^+0-9]/', '', $landline)) ?>"><?= h($landline) ?></a></p>
    <p><strong>Email</strong><br><a href="mailto:<?= h($email) ?>"><?= h($email) ?></a></p>
    <p><strong>Website</strong><br><?= h($website) ?> <span class="small">(example domain; not a live hotel website)</span></p>
    <p><strong>Opening hours</strong><br><?= h($openingHours) ?></p>
    <p class="small"><strong>Sample contact details provided for this project.</strong> Verify the address, numbers and email before publishing. The example.com website is a placeholder.</p>
    <a class="btn" href="rooms.php">Browse rooms</a>
  </section>
  <section class="panel contact-map-panel">
    <h2>Google Maps</h2>
    <?php if (!$hasLocation): ?>
      <p class="alert" role="status"><strong>Sample map only:</strong> Jaffna city is shown below. This is <strong>not</strong> Green Leaf Grand Hotel's verified location. The supplied address is sample data; configure a verified map location before publishing.</p>
    <?php else: ?>
      <p class="small">Map search based on your configured location. Confirm the correct pin before giving guests directions.</p>
    <?php endif; ?>
    <iframe class="contact-map" title="Google Maps <?= $hasLocation ? 'hotel location search' : 'Jaffna city sample map' ?>" src="<?= h($mapUrl) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
    <p><a class="btn muted" href="<?= h($mapLink) ?>" target="_blank" rel="noopener noreferrer">Open Google Maps ↗</a></p>
  </section>
</div>
<?php uiFooter(); ?>
