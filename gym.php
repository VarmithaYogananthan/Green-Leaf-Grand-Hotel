<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

requireCustomer();

if (empty($_SESSION['booking_flow'])) {
    redirect('rooms.php');
}

$stmt=$pdo->prepare("SELECT * FROM hms_services WHERE code=? AND is_active=1 LIMIT 1");
$stmt->execute(['gym']);
$gym=$stmt->fetch();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $answer=$_POST['gym']??'';
    if (!in_array($answer,['yes','no'],true) || ($answer==='yes' && !$gym)) {
        flash('Choose an available option.','error');
        redirect('gym.php');
    }
    $_SESSION['booking_flow']['gym']=$answer==='yes';
    redirect('food.php');
}

uiHeader('Gym');
?>

<link rel="stylesheet" href="booking-flow.css">

<div class="flow-container">

    <div class="flow-progress">
        <span>1 Room</span>
        <span>2 Parking</span>
        <span>3 Spa</span>
        <span class="active">4 Gym</span>
        <span>5 Food</span>
        <span>6 Payment</span>
    </div>

    <div class="service-card">

        <div class="service-image gym-image">
            🏋️
        </div>

        <div class="service-content">

            <span class="step-label">STEP 4 OF 6</span>

            <h1>Would you like Gym?</h1>

            <p>
                Keep your fitness routine active during your stay.
            </p>

            <?php if ($gym): ?>

                <div class="service-price">
                    LKR <?= number_format((float)$gym['price'], 2) ?>
                    / <?= h($gym['billing_unit']) ?>
                </div>

            <?php else: ?><p class="small">This service is currently unavailable. You can skip it.</p><?php endif; ?>

            <form method="post">

                <?= csrfInput() ?>

                <div class="yes-no">

                    <button
                        type="submit"
                        name="gym"
                        value="yes"
                        class="choice yes" <?= !$gym ? "disabled" : "" ?>
                    >
                        ✓ Yes, add Gym
                    </button>

                    <button
                        type="submit"
                        name="gym"
                        value="no"
                        class="choice no"
                    >
                        × No, skip Gym
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php uiFooter(); ?>
