<?php

require __DIR__ . '/config.php';
require_once __DIR__.'/stay-guide.php';

/*
|--------------------------------------------------------------------------
| Get Room ID
|--------------------------------------------------------------------------
*/
$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
) ?: 0;


/*
|--------------------------------------------------------------------------
| Get Active Room
|--------------------------------------------------------------------------
*/
$room = activeRoom($id);

if (!$room) {
    errorPage(
        'Room not found',
        'Please choose another room.',
        404
    );
}


/*
|--------------------------------------------------------------------------
| Check Guest Login
|--------------------------------------------------------------------------
*/
$user = guest();

if (!$user) {

    $_SESSION['booking_return'] = 'bookroom.php?id=' . $id;

    redirect('login.php?room_id=' . $id);
}


/*
|--------------------------------------------------------------------------
| Customer Account Required
|--------------------------------------------------------------------------
*/
if (($user['role'] ?? '') !== 'customer') {

    errorPage(
        'Customer account required',
        'Please sign in with a customer account.',
        403
    );
}


/*
|--------------------------------------------------------------------------
| Page Header
|--------------------------------------------------------------------------
*/
uiHeader('Book room');

?>

<section class="panel">

    <div class="grid">

        <!-- Room Image -->
        <div>

            <img src="<?= h(glRoomPhoto($room)) ?>" style="width:100%;border-radius:12px"
                alt="<?= h($room['room_type'] ?? 'Room') ?>">

        </div>


        <!-- Room Information -->
        <div>

            <h1>
                <?= h($room['room_type'] ?? 'Room') ?>
                ·
                <?= h($room['room_number'] ?? '') ?>
            </h1>


            <p>
                <?= h(glDescription($room)) ?>
            </p>


            <p>
                <?=h(GL_LEVELS[glLevel($room)])?> · <strong>Type:</strong>
                <?= h($room['room_type'] ?? '') ?>

                ·

                <strong>Capacity:</strong>
                <?= (int)($room['max_guests'] ?? 0) ?>
                guests
            </p>


            <h2>
                <?= money((float)($room['price_per_night'] ?? 0)) ?>
                / night
            </h2>

        </div>

    </div>

</section>


<section class="panel">
    <h2>Reserve this room</h2>
    <p>Choose your dates, then select any parking, wellness and meal options.
       A temporary hold lasts 30 minutes. Confirm using verified online/card payment or choose pay at reception.</p>
    <a class="btn" href="booking.php?room_id=<?= (int)$id ?>">Continue to booking</a>
    <a class="btn muted" href="rooms.php">Back to rooms</a>
</section>
<?php uiFooter(); ?>

