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
