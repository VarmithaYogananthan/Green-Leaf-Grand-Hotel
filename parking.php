<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

$user = requireCustomer();

if (empty($_SESSION['booking_flow'])) {
    redirect('rooms.php');
}

$flow = $_SESSION['booking_flow'];

$stmt=$pdo->prepare("SELECT * FROM hms_services WHERE code=? AND is_active=1 LIMIT 1");
$stmt->execute(['parking']);
$parking=$stmt->fetch();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $answer=$_POST['parking']??'';
    if (!in_array($answer,['yes','no'],true) || ($answer==='yes' && !$parking)) {
        flash('Choose an available option.','error');
        redirect('parking.php');
    }
    $_SESSION['booking_flow']['parking']=$answer==='yes';
    redirect('spa.php');
}

uiHeader('Parking');
?>

<link rel="stylesheet" href="booking-flow.css">

<div class="flow-container">

    <div class="flow-progress">
        <span>1 Room</span>
        <span class="active">2 Parking</span>
        <span>3 Spa</span>
        <span>4 Gym</span>
        <span>5 Food</span>
        <span>6 Payment</span>
    </div>

    <div class="service-card">

        <div class="service-image parking-image">
            🚗
        </div>

        <div class="service-content">

            <span class="step-label">STEP 2 OF 6</span>

            <h1>Do you need Parking?</h1>

            <p>
                Secure parking is available for hotel guests.
            </p>

            <?php if ($parking): ?>

            <div class="service-price">
                LKR <?= number_format((float)$parking['price'], 2) ?>
                / <?= h($parking['billing_unit']) ?>
            </div>

            <?php else: ?><p class="small">This service is currently unavailable. You can skip it.</p><?php endif; ?>

            <form method="post">

                <?= csrfInput() ?>

                <div class="yes-no">

                    <button type="submit" name="parking" value="yes" class="choice yes" <?= !$parking ? "disabled" : "" ?>>
                        ✓ Yes, I need parking
                    </button>

                    <button type="submit" name="parking" value="no" class="choice no">
                        × No, skip parking
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php uiFooter(); ?>
