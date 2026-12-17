<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$user=requireCustomer();
$flow=$_SESSION['booking_flow']??null;
if (!$flow || !($room=activeRoom((int)$flow['room_id']))) redirect('rooms.php');
try {
    $nights=validateDates($flow['check_in'],$flow['check_out']);
    if ((int)$flow['guests']<1 || (int)$flow['guests']>(int)$room['max_guests']) {
        throw new DomainException('Room capacity has changed. Please choose your dates again.');
    }
} catch (DomainException $e) {
    flash($e->getMessage(),'error'); redirect('booking.php?room_id='.(int)$room['id']);
}
$codes=array_values(array_filter(['parking','spa','gym','breakfast','lunch','dinner'],fn($code)=>!empty($flow[$code])));
$services=[];
if ($codes) {
    $q=$pdo->prepare('SELECT * FROM hms_services WHERE is_active=1 AND code IN ('.implode(',',array_fill(0,count($codes),'?')).')');
    $q->execute($codes); $services=$q->fetchAll();
    if (count($codes)!==count($services)) {
        flash('A selected service is no longer available. Please choose your options again.','error');
        redirect('parking.php');
    }
}
$discount=(float)($pdo->query("SELECT discount_percent FROM hms_channel_rates WHERE channel='website'")->fetchColumn()?:0);
$roomTotal=channelPrice((float)$room['price_per_night'],$nights,$discount);
$extrasTotal=0.0;
foreach ($services as $service) $extrasTotal+=round((float)$service['price']*($service['billing_unit']==='per_night'?$nights:1),2);
$total=round($roomTotal+$extrasTotal,2);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    try {
        $bookingId=createBooking([
            'user_id'=>(int)$user['id'],'room_id'=>(int)$room['id'],
            'guest_name'=>$user['name'],'guest_email'=>$user['email'],'guest_phone'=>$user['phone'],
            'check_in'=>$flow['check_in'],'check_out'=>$flow['check_out'],'guests'=>(int)$flow['guests'],
            'source'=>'website','services'=>array_column($services,'id'),
            'expected_total'=>isset($_POST['quoted_total']) && is_numeric($_POST['quoted_total']) ? (float)$_POST['quoted_total'] : -1
        ]);
        unset($_SESSION['booking_flow']);
        flash('Room held for 30 minutes. Pay to confirm your booking.','success');
        redirect('booking_details.php?id='.$bookingId);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $error=$e instanceof DomainException?$e->getMessage():'Unable to reserve the room. Please try again.';
    }
}
uiHeader('Booking Summary');
?>

<link rel="stylesheet" href="booking-flow.css">

<div class="flow-container">

    <div class="flow-progress">
        <span>1 Room ✓</span>
        <span>2 Parking ✓</span>
        <span>3 Spa ✓</span>
        <span>4 Gym ✓</span>
        <span>5 Food ✓</span>
        <span class="active">6 Payment</span>
    </div>

    <div class="summary-card">

        <span class="step-label">
            FINAL STEP
        </span>

        <h1>Review Your Booking</h1>

        <?php if ($error): ?>

            <div class="flow-error">
                <?= h($error) ?>
            </div>

        <?php endif; ?>

        <div class="summary-section">

            <h3>🏨 Room</h3>

            <div class="summary-row">
                <span><?= h($room['room_name']) ?></span>

                <strong>
                    LKR <?= number_format($roomTotal, 2) ?>
                </strong>
            </div>

            <div class="summary-row small-row">
                <span>
                    <?= h($flow['check_in']) ?>
                    →
                    <?= h($flow['check_out']) ?>
                </span>

                <span>
                    <?= $nights ?> night<?= $nights > 1 ? 's' : '' ?>
                </span>
            </div>

        </div>

        <div class="summary-section">

            <h3>✨ Extra Services</h3>

            <?php if (!$services): ?>

                <div class="summary-empty">
                    No extra services selected.
                </div>

            <?php else: ?>

                <?php foreach ($services as $service): ?>

                    <?php
                    $line =
                        (float)$service['price'];

                    if ($service['billing_unit'] === 'per_night') {
                        $line *= $nights;
                    }
                    ?>

                    <div class="summary-row">

                        <span>
                            <?= h($service['name']) ?>
                        </span>

                        <strong>
                            LKR <?= number_format($line, 2) ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

        <div class="total-box">

            <span>Total Amount</span>

            <strong>
                LKR <?= number_format($total, 2) ?>
            </strong>

        </div>

        <form method="post">

            <?= csrfInput() ?>
            <input type="hidden" name="quoted_total" value="<?= h(number_format($total,2,'.','')) ?>">

            <button class="next-button">
                Hold room for 30 minutes →
            </button>

        </form>

    </div>

</div>

<?php uiFooter(); ?>
