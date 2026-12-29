<?php
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';
[$start,$end]=glStayDates([]); // Date input minimums only.
$canBook=(guest()['role']??'')==='customer';
$roomTypes=[];
foreach($pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY price_per_night, room_number')->fetchAll() as $room) {
    $type=glType($room);
    if(!isset($roomTypes[$type]))$roomTypes[$type]=$room;
}
$featured=array_slice(array_values($roomTypes),0,3);
$property=glProperty();
uiHeader('Welcome');
?>
<section class="gl-home-hero" aria-labelledby="welcome-heading">
    <div class="gl-hero-copy">
        <p class="gl-eyebrow">Welcome to <?=h($property['name'])?></p>
        <h1 id="welcome-heading">A stay worth<br>remembering.</h1>
        <p>Find a room that feels right, plan your extras, and look forward to a comfortable stay. Your reservation, all in one place.</p>
        <div class="gl-hero-actions"><a class="gl-gold-btn" href="#check-availability">Find your room</a><a class="gl-outline-btn" href="activities.php">Explore experiences</a></div>
    </div>
    <div class="gl-hero-caption"><span>01</span> Hotel &amp; guest experience</div>
</section>
<section id="check-availability" class="gl-availability-bar" aria-label="Search room availability">
    <div><p class="gl-eyebrow">Plan your stay</p><h2><?=$canBook?'Check availability':'Find your room'?></h2><p>Prices in LKR per night</p></div>
    <?php if($canBook):?>
    <form method="get" action="rooms.php">
        <label>Arrival<input type="date" name="check_in" min="<?=h($start)?>" value="" required></label>
        <label>Departure<input type="date" name="check_out" min="<?=h($end)?>" value="" required></label>
        <button type="submit">Search rooms <span aria-hidden="true">→</span></button>
    </form>
    <?php else:?>
    <div><p>Sign in first to choose your dates and check room availability.</p><div class="actions"><a class="btn" href="login.php">Customer login</a><a class="btn muted" href="rooms.php">Browse rooms</a></div></div>
    <?php endif;?>
</section>
<section class="gl-home-section">
    <div class="gl-section-heading"><div><p class="gl-eyebrow">Make yourself at home</p><h2>Discover our rooms</h2><p>Choose from the room types in our current catalogue.</p></div><a class="gl-text-link" href="rooms.php">All rooms →</a></div>
    <?php if($featured):?><div class="gl-home-cards">
    <?php foreach($featured as $room):?><article class="gl-home-card">
        <img src="<?=h(glRoomPhoto($room))?>" alt="<?=h($room['room_type'])?>" loading="lazy" width="480" height="300">
        <div><span class="gl-eyebrow">Sleeps <?= (int)$room['max_guests'] ?></span><h3><?=h($room['room_type'])?></h3><p><?=h(glDescription($room))?></p><footer><strong>From <?=money($room['price_per_night'])?> <small>/ night</small></strong><a class="gl-text-link" href="rooms.php">View rooms →</a></footer></div>
    </article><?php endforeach;?>
    </div><?php else:?><div class="panel"><p>No rooms are currently listed. Please check back or contact reception.</p></div><?php endif;?>
    <p class="small">Room photos are illustrative; availability and facility details are confirmed in the reservation flow.</p>
</section>
<section class="gl-stay-story">
    <img src="gl-gallery/lobby.webp" alt="Illustrative hotel reception area" loading="lazy" width="640" height="420">
    <div><p class="gl-eyebrow">More than a room</p><h2>Make the most of your time.</h2><p>Browse the current dining, wellness, parking and additional service options. Choose the available extras that suit your booking.</p><a class="btn" href="activities.php">Explore extra activities →</a></div>
</section>
<section class="gl-home-section gl-booking-journey">
    <div class="gl-section-heading"><div><p class="gl-eyebrow">Simple from start to finish</p><h2>Your reservation in four steps</h2></div></div>
    <div class="gl-journey-grid">
        <article><span>01</span><h3>Sign in &amp; choose dates</h3><p>See rooms available for your stay.</p></article>
        <article><span>02</span><h3>Personalize</h3><p>Select optional activities and review your bill.</p></article>
        <article><span>03</span><h3>Confirm</h3><p>Choose an available payment method or pay at reception if offered.</p></article>
        <article><span>04</span><h3>Manage</h3><p>See reservation details and follow guest service requests.</p></article>
    </div>
    <div class="gl-home-cta"><a class="btn" href="rooms.php">Start your reservation</a><a class="gl-text-link" href="contact.php">Contact reception →</a></div>
</section>
<?php uiFooter(); ?>
