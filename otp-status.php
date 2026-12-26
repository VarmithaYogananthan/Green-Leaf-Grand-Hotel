<?php
declare(strict_types=1);

// The database clock is authoritative on both the login and resend pages.
function glLatestChallenge(PDO $pdo,int $uid): array {
    $stmt=$pdo->prepare('SELECT id, (used_at IS NULL AND expires_at>UTC_TIMESTAMP() AND attempts<5) AS usable,
        LEAST(60,GREATEST(0,60-TIMESTAMPDIFF(SECOND,created_at,UTC_TIMESTAMP()))) AS remaining
        FROM hms_otps WHERE user_id=? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$uid]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['id'=>0,'remaining'=>0,'usable'=>0];
}
function glDeliveryHint(PDO $pdo,string $email): string {
    // Only return fixed categories, never PHPMailer details or credentials.
    try {
        $q=$pdo->prepare("SELECT error_detail FROM hms_notifications WHERE event_name='otp' AND recipient=? AND status='failed' ORDER BY id DESC LIMIT 1");
        $q->execute([$email]);
        $reason=(string)$q->fetchColumn();
        foreach ([
            'authenticate'=>'SMTP sign-in failed. Ask the hotel to check the sender account.',
            'certificate'=>'The mail server certificate could not be verified.',
            'timed out'=>'The mail server did not respond in time.',
            'connect'=>'The hotel could not connect to its mail server.',
            'not configured'=>'Email delivery is not configured.',
            'recipient'=>'The mail server rejected the destination address.'
        ] as $match=>$msg) if (stripos($reason,$match)!==false) return $msg;
    } catch(Throwable $ignored) {}
    return 'The hotel could not send a login code. Please contact reception if this continues.';
}
