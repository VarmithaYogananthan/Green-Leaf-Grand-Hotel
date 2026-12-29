<?php

declare(strict_types=1);


/**
 * Escape HTML output safely.
 */
function h(string $text): string
{
    return htmlspecialchars(
        $text,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/**
 * Format money.
 */
function money(float|string|int $amount): string
{
    return 'LKR ' . number_format(
        (float)$amount,
        2,
        '.',
        ','
    );
}


/**
 * Calculate number of nights.
 */
function nights(
    string $start,
    string $end
): int {

    $a = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $start,
        new DateTimeZone('UTC')
    );

    $b = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $end,
        new DateTimeZone('UTC')
    );


    if (
        !$a ||
        !$b ||
        $a->format('Y-m-d') !== $start ||
        $b->format('Y-m-d') !== $end ||
        $a >= $b
    ) {

        throw new DomainException(
            'Check-out must be after check-in.'
        );
    }


    $days = (int)$a->diff($b)->days;


    if ($days > 365) {

        throw new DomainException(
            'Maximum stay is 365 nights.'
        );
    }


    return $days;
}


/**
 * Calculate booking channel price.
 */
function channelPrice(
    float $nightRate,
    int $nightCount,
    float $discount
): float {

    if (
        $nightRate < 0 ||
        $nightCount < 1 ||
        $discount < 0 ||
        $discount > 100
    ) {

        throw new DomainException(
            'Invalid rate or discount.'
        );
    }


    return round(
        $nightRate *
        $nightCount *
        (1 - $discount / 100),
        2
    );
}


/**
 * Calculate checkout amount due.
 */
function checkoutDue(
    float $finalTotal,
    float $paid
): float {

    return round(
        max(0, $finalTotal - $paid),
        2
    );
}


/**
 * PayHere payment signature.
 */
function payhereSignature(
    string $merchant,
    string $order,
    string $amount,
    string $currency,
    string $secret
): string {

    return strtoupper(
        md5(
            $merchant .
            $order .
            $amount .
            $currency .
            strtoupper(md5($secret))
        )
    );
}


/**
 * PayHere callback signature.
 */
function payhereCallbackSignature(
    string $merchant,
    string $order,
    string $amount,
    string $currency,
    string $status,
    string $secret
): string {

    return strtoupper(
        md5(
            $merchant .
            $order .
            $amount .
            $currency .
            $status .
            strtoupper(md5($secret))
        )
    );
}


/**
 * Return safe disposition for verified PayHere SUCCESS notification.
 *
 * All amount arguments use integer cents.
 * Calling handler must lock the booking row.
 */
function paymentDisposition(
    string $phase,
    string $bookingStatus,
    ?string $holdExpiresUtc,
    int $paymentCents,
    int $remainingCents,
    int $nowUnix
): string {

    if (
        $paymentCents <= 0 ||
        $remainingCents < $paymentCents
    ) {

        return 'reconciliation_required';
    }


    if ($phase === 'booking') {

        return
            $bookingStatus === 'held' &&
            $holdExpiresUtc !== null &&
            strtotime($holdExpiresUtc) > $nowUnix &&
            $paymentCents === $remainingCents

            ? 'confirm_booking'

            : 'reconciliation_required';
    }


    if ($phase === 'checkout') {

        return $bookingStatus === 'checkout_pending'
            ? 'pay_checkout'
            : 'reconciliation_required';
    }


    return 'reconciliation_required';
}


/** Never infer permission to collect payment from an unknown or empty reservation status. */
function glBookingStatus(array $booking): ?string {
    $status=$booking['status']??null;
    return is_string($status) && in_array($status,['held','confirmed','checked_in','checkout_pending','completed','cancelled','expired'],true)
        ? $status : null;
}

/** Only reservations that have never been occupied may be cancelled. */
function canCancelBooking(array $booking): bool {
    return in_array($booking['status'] ?? '', ['held','confirmed'], true)
        && empty($booking['checked_in_at']) && empty($booking['checked_out_at']);
}

/** An unpaid room hold can be confirmed for payment at reception. */
function canConfirmAtReception(array $booking, int $now): bool {
    return ($booking['status'] ?? '') === 'held'
        && !empty($booking['hold_expires_at'])
        && strtotime($booking['hold_expires_at'].' UTC') > $now;
}

function hotelLocalTime(?string $utc): string {
    if (!$utc) return 'Not recorded';
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Colombo'))->format('d M Y, h:i A').' SLST';
}

/** Shared notification/receipt text; amounts are calculated on the server. */
function reservationMessage(array $b, array $extras, string $event, float $paid, float $refunded, float $pendingRefund,
    string $arrival='14:00', string $departure='11:00'): string {
    $total=(float)($b['final_total'] ?? $b['total_amount']);
    $cancelled=in_array($b['status'],['cancelled','expired'],true);
    $lines=[
        'Green Leaf Grand - Booking '.strtoupper($event),
        'Reference: '.$b['reference'],
        'Guest: '.($b['guest_name']??'Guest'),
        'Room: '.$b['room_number'].' - '.$b['room_name'],
        'Booked: '.hotelLocalTime($b['created_at'] ?? null),
        'Confirmed: '.hotelLocalTime($b['confirmed_at'] ?? null),
        'Check-in: '.$b['check_in'].' '.$arrival.' SLST',
        'Check-out: '.$b['check_out'].' '.$departure.' SLST',
        'Guests: '.$b['guests'].' · Nights: '.nights($b['check_in'],$b['check_out']),
        'Room charge: '.money($b['room_amount']),
        'Activities:'
    ];
    if (!$extras) $lines[]='None';
    foreach ($extras as $extra) $lines[]=$extra['name'].' x'.$extra['quantity'].': '.money($extra['line_total']);
    if ($cancelled) {
        $lines[]='Original reservation: '.money($b['total_amount']);
        $lines[]='Cancellation adjustment: -'.money($b['total_amount']);
    }
    $lines[]='Total bill: '.money($cancelled?0:$total);
    $lines[]='Net paid: '.money($paid);
    $lines[]='Refunded: '.money($refunded);
    $lines[]='Refund pending: '.money($pendingRefund);
    $lines[]='Balance due: '.money($cancelled?0:checkoutDue($total,$paid));
    if ($cancelled) $lines[]='Cancelled - no further charges. Refunds require actual provider/reception confirmation.';
    elseif ($paid < $total) $lines[]='Pay remaining balance at reception or on the secure checkout page.';
    if(in_array($event,['confirmed','checkout_payment','completed'],true))$lines[]='Thank you for choosing Green Leaf Grand!';
    return implode("\n",$lines);
}
