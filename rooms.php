<?php
require __DIR__ . '/config.php';
$rooms = $pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY CAST(room_number AS UNSIGNED), room_number')->fetchAll();
$currentUser = guest();
uiHeader('Rooms');
?>
<section class="rooms-heading"><span class="tag">Green Leaf Grand</span><h1>Our Rooms</h1><p>Choose a room to see its details and continue to booking. Prices shown are per night before optional services.</p></section>
<div class="rooms-grid">
<?php foreach ($rooms as $room):
    $number = (string)$room['room_number'];
    $type = (string)$room['room_type'];
    $roomId = (int)$room['id'];
    $bookingLink = $currentUser ? 'bookroom.php?id='.$roomId : 'login.php?room_id='.$roomId;
    $description = trim((string)($room['description'] ?? ''));
    $description = preg_replace('/\s+/', ' ', $description);
    // Avoid repeating room numbers/floor metadata already shown on the card.
    $description = preg_replace('/^Floor:\s*[^.]+\.\s*Room number:\s*[^.]+\.\s*/i', '', $description);
?>
<article class="room-card">
  <img class="room-card-photo" src="<?=h(roomImage($room))?>" alt="<?=h($type)?> bedroom" loading="lazy">
  <div class="room-card-body">
    <span class="tag"><?=h($type)?></span>
    <h2><?=h($type)?> <span class="room-card-number">· Room <?=h($number)?></span></h2>
    <p class="room-card-floor">First Floor · Up to <?=(int)$room['max_guests']?> guest(s)</p>
    <p class="room-card-description"><?=h($description)?></p>
    <p class="room-card-price"><?=money($room['price_per_night'])?> <small>/ night</small></p>
    <div class="room-card-actions">
      <a class="btn" href="<?=h($bookingLink)?>">Book</a>
      <a class="room-review-link" href="room_reviews.php?id=<?=$roomId?>">Room reviews</a>
    </div>
  </div>
</article>
<?php endforeach; ?>
</div>
<?php if (!$rooms): ?><section class="panel">No active rooms are available in the new room catalog.</section><?php endif; ?>
<?php uiFooter(); ?>
