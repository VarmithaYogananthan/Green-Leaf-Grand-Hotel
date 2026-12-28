<?php
declare(strict_types=1);

require __DIR__ . '/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';

$roomId = (int)($_GET['room_id'] ?? $_POST['room_id'] ?? 0);

if ($roomId <= 0) {
    redirect('rooms.php');
}
$user=guest();
if($_SERVER['REQUEST_METHOD']==='GET'&&(!$user||$user['role']!=='customer')){
    redirect(($user?'bookroom.php?id=':'login.php?room_id=').$roomId.glDateSuffix($_GET));
}
$user=requireCustomer();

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
$previous=$_SESSION['booking_flow']??[];
if ((int)($previous['room_id']??0)!==$roomId || (int)($previous['user_id']??0)!==(int)$user['id']) $previous=[];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $checkIn  = trim((string)($_POST['check_in'] ?? ''));
    $checkOut = trim((string)($_POST['check_out'] ?? ''));
    $guests   = (int)($_POST['guests'] ?? 1);

    try {
        validateDates($checkIn,$checkOut);
        if($own=glOwnHold($pdo,(int)$user['id'],$roomId,$checkIn,$checkOut))redirect('payment.php?id='.$own);
        if(isset(glBookedRooms($pdo,$checkIn,$checkOut)[$roomId]))throw new DomainException('Room not available for these dates. Please select another room or dates.');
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

            'services'   => ((int)($_SESSION['booking_flow']['room_id']??0)===$roomId && (int)($_SESSION['booking_flow']['user_id']??0)===(int)$user['id']) ? ($_SESSION['booking_flow']['services']??[]) : [],
            'user_id'    => (int)$user['id']
        ];

        redirect('booking_activities.php');
    }
}

uiHeader('Book Room');
?>

<link rel="stylesheet" href="booking-flow.css?v=3">

<div class="flow-container">

    <div class="flow-progress">
        <span class="active">1 Room</span>
        <span>2 Activities</span>
        <span>3 Review &amp; payment</span>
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

        <section aria-label="Guest contact" style="overflow-wrap:anywhere;margin:16px 0">
            <img src="<?=h(glRoomPhoto($room))?>" alt="Room preview" style="width:100%;max-height:230px;object-fit:cover;border-radius:14px">
            <p><?=h(GL_LEVELS[glLevel($room)])?> · <?=h(glDescription($room))?></p>
            <h3>Guest details</h3>
            <strong><?=h((string)$user['name'])?></strong><br>
            <?=h((string)$user['email'])?> · <?=h((string)$user['phone'])?>
            <p class="small">Please bring your NIC or passport for check-in. No ID number is required online.</p>
        </section>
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
                        value="<?= h($_POST['check_in'] ?? $previous['check_in'] ?? (is_string($_GET['check_in']??null)?$_GET['check_in']:'')) ?>"
                    >
                </div>

                <div class="booking-field">
                    <label>Check-out</label>

                    <input
                        type="date"
                        name="check_out"
                        min="<?= (new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')))->format('Y-m-d') ?>"
                        required
                        value="<?= h($_POST['check_out'] ?? $previous['check_out'] ?? (is_string($_GET['check_out']??null)?$_GET['check_out']:'')) ?>"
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
                    value="<?= (int)($_POST['guests'] ?? $previous['guests'] ?? 1) ?>"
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
                Choose activities →
            </button>

        </form>

    </div>

</div>

<?php uiFooter(); ?>
