<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

$user = requireCustomer();

$roomId = (int)($_GET['room_id'] ?? $_POST['room_id'] ?? 0);

if ($roomId <= 0) {
    redirect('rooms.php');
}

$stmt = $pdo->prepare("
    SELECT *
    FROM hms_rooms
    WHERE id = ?
      AND is_active = 1
    LIMIT 1
");

$stmt->execute([$roomId]);

$room = $stmt->fetch();

if (!$room) {
    flash('Room not available.', 'error');
    redirect('rooms.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $checkIn  = trim((string)($_POST['check_in'] ?? ''));
    $checkOut = trim((string)($_POST['check_out'] ?? ''));
    $guests   = (int)($_POST['guests'] ?? 1);

    try {
        validateDates($checkIn,$checkOut);
        if ($guests < 1 || $guests > (int)$room['max_guests']) {
            throw new DomainException('Invalid number of guests for this room.');
        }
    } catch (DomainException $e) { $error=$e->getMessage(); }
    if ($error==='') {

        /*
         * Save booking information temporarily in session.
         * We do NOT create the final booking yet.
         */

        $_SESSION['booking_flow'] = [
            'room_id'    => $roomId,
            'check_in'   => $checkIn,
            'check_out'  => $checkOut,
            'guests'     => $guests,

            // Extras start empty.
            'parking'    => false,
            'spa'        => false,
            'gym'        => false,
            'breakfast'  => false,
            'lunch'      => false,
            'dinner'     => false
        ];

        redirect('parking.php');
    }
}

uiHeader('Book Room');
?>

<link rel="stylesheet" href="booking-flow.css">

<div class="flow-container">

    <div class="flow-progress">
        <span class="active">1 Room</span>
        <span>2 Parking</span>
        <span>3 Spa</span>
        <span>4 Gym</span>
        <span>5 Food</span>
        <span>6 Payment</span>
    </div>

    <div class="flow-card">

        <div class="flow-heading">
            <span class="flow-icon">🏨</span>

            <div>
                <h1>Book Your Room</h1>
                <p><?= h($room['room_name']) ?></p>
            </div>
        </div>

        <?php if ($error): ?>

            <div class="flow-error">
                <?= h($error) ?>
            </div>

        <?php endif; ?>

        <form method="post">

            <?= csrfInput() ?>

            <input
                type="hidden"
                name="room_id"
                value="<?= (int)$roomId ?>"
            >

            <div class="booking-grid">

                <div class="booking-field">
                    <label>Check-in</label>

                    <input
                        type="date"
                        name="check_in"
                        min="<?= (new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->format('Y-m-d') ?>"
                        required
                        value="<?= h($_POST['check_in'] ?? '') ?>"
                    >
                </div>

                <div class="booking-field">
                    <label>Check-out</label>

                    <input
                        type="date"
                        name="check_out"
                        min="<?= (new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')))->format('Y-m-d') ?>"
                        required
                        value="<?= h($_POST['check_out'] ?? '') ?>"
                    >
                </div>

            </div>

            <div class="booking-field">

                <label>Number of Guests</label>

                <input
                    type="number"
                    name="guests"
                    min="1"
                    max="<?= (int)$room['max_guests'] ?>"
                    value="<?= (int)($_POST['guests'] ?? 1) ?>"
                    required
                >

                <small>
                    Maximum <?= (int)$room['max_guests'] ?> guests
                </small>

            </div>

            <div class="room-price">

                <span>Room price</span>

                <strong>
                    LKR <?= number_format((float)$room['price_per_night'], 2) ?>
                    / night
                </strong>

            </div>

            <button class="next-button">
                Continue to Parking →
            </button>

        </form>

    </div>

</div>

<?php uiFooter(); ?>
