<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

requireCustomer();

if (empty($_SESSION['booking_flow'])) {
    redirect('rooms.php');
}

$stmt=$pdo->prepare("SELECT * FROM hms_services WHERE code=? AND is_active=1 LIMIT 1");
$stmt->execute(['spa']);
$spa=$stmt->fetch();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $answer=$_POST['spa']??'';
    if (!in_array($answer,['yes','no'],true) || ($answer==='yes' && !$spa)) {
        flash('Choose an available option.','error');
        redirect('spa.php');
    }
    $_SESSION['booking_flow']['spa']=$answer==='yes';
    redirect('gym.php');
}

uiHeader('Spa');
?>

<link rel="stylesheet" href="booking-flow.css">

<div class="flow-container">

    <div class="flow-progress">
        <span>1 Room</span>
        <span>2 Parking</span>
        <span class="active">3 Spa</span>
        <span>4 Gym</span>
        <span>5 Food</span>
        <span>6 Payment</span>
    </div>

    <div class="service-card">

        <div class="service-image spa-image">
            🧖
        </div>

        <div class="service-content">

            <span class="step-label">STEP 3 OF 6</span>

            <h1>Would you like Spa?</h1>

            <p>
                Relax and enjoy our spa and wellness service.
            </p>

            <?php if ($spa): ?>

                <div class="service-price">
                    LKR <?= number_format((float)$spa['price'], 2) ?>
                    / <?= h($spa['billing_unit']) ?>
                </div>

            <?php else: ?><p class="small">This service is currently unavailable. You can skip it.</p><?php endif; ?>

            <form method="post">

                <?= csrfInput() ?>

                <div class="yes-no">

                    <button
                        type="submit"
                        name="spa"
                        value="yes"
                        class="choice yes" <?= !$spa ? "disabled" : "" ?>
                    >
                        ✓ Yes, add Spa
                    </button>

                    <button
                        type="submit"
                        name="spa"
                        value="no"
                        class="choice no"
                    >
                        × No, skip Spa
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php uiFooter(); ?>
