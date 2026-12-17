<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

requireCustomer();

if (empty($_SESSION['booking_flow'])) {
    redirect('rooms.php');
}

$stmt = $pdo->query("
    SELECT code, name, price, billing_unit
    FROM hms_services
    WHERE code IN ('breakfast','lunch','dinner')
      AND is_active = 1
");

$services = [];

foreach ($stmt->fetchAll() as $row) {
    $services[$row['code']] = $row;
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    foreach (['breakfast','lunch','dinner'] as $code) {
        $_SESSION['booking_flow'][$code]=isset($_POST[$code]) && isset($services[$code]);
    }
    redirect('booking_payment.php');
}
uiHeader('Food Options');
?>

<link rel="stylesheet" href="booking-flow.css">

<div class="flow-container">

    <div class="flow-progress">
        <span>1 Room</span>
        <span>2 Parking</span>
        <span>3 Spa</span>
        <span>4 Gym</span>
        <span class="active">5 Food</span>
        <span>6 Payment</span>
    </div>

    <div class="food-card">

        <span class="step-label">STEP 5 OF 6</span>

        <h1>Food & Dining</h1>

        <p>
            Select the meals you would like during your stay.
        </p>

        <form method="post">

            <?= csrfInput() ?>

            <div class="food-grid">

                <?php
                $foodItems = [
                    'breakfast' => ['🍳', 'Breakfast'],
                    'lunch'     => ['🍛', 'Lunch'],
                    'dinner'    => ['🍽️', 'Dinner']
                ];
                ?>

                <?php foreach ($foodItems as $code => $item): ?>

                    <label class="food-option">

                        <input
                            type="checkbox"
                            name="<?= h($code) ?>"
                            value="1" <?= !isset($services[$code]) ? "disabled" : "" ?>
                        >

                        <span class="food-icon">
                            <?= $item[0] ?>
                        </span>

                        <span class="food-info">

                            <strong>
                                <?= h($item[1]) ?>
                            </strong>

                            <?php if (isset($services[$code])): ?>

                                <small>
                                    LKR
                                    <?= number_format(
                                        (float)$services[$code]['price'],
                                        2
                                    ) ?>
                                    /
                                    <?= h($services[$code]['billing_unit']) ?>
                                </small>

                            <?php else: ?>

                                <small>
                                    Currently unavailable
                                </small>

                            <?php endif; ?>

                        </span>

                        <span class="food-check">
                            ✓
                        </span>

                    </label>

                <?php endforeach; ?>

            </div>

            <div class="food-note">
                You can skip all food options if you do not need them.
            </div>

            <button class="next-button">
                Continue to Payment →
            </button>

        </form>

    </div>

</div>

<?php uiFooter(); ?>
