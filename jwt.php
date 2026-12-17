<?php
declare(strict_types=1);
/** Session-bound JWT: 15-minute hard expiry, no automatic refresh. */
const HOTEL_JWT_TTL = 900;

function hotelJwtSecret(): string {
    $secret = cfg('jwt_secret', '');
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new RuntimeException('Configure a random jwt_secret (at least 32 bytes) in hotel-secrets.php outside the web root.');
    }
    return $secret;
}

function hotelJwtBase64Url(string $bytes): string {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function hotelJwtDecodePart(string $part): ?string {
    if ($part === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/D', $part)) return null;
    $decoded = base64_decode(strtr($part, '-_', '+/').str_repeat('=', (4-strlen($part)%4)%4), true);
    return $decoded === false || hotelJwtBase64Url($decoded) !== $part ? null : $decoded;
}

function hotelJwtIssue(int $userId, string $role): string {
    if ($userId < 1 || !in_array($role, ['admin','customer'], true)) throw new InvalidArgumentException('Invalid JWT principal.');
    $now=time();
    $header=hotelJwtBase64Url(json_encode(['alg'=>'HS256','typ'=>'JWT'], JSON_THROW_ON_ERROR));
    $payload=hotelJwtBase64Url(json_encode([
        'iss'=>'greenleaf-hms', 'aud'=>'greenleaf-hms-web', 'sub'=>(string)$userId,
        'role'=>$role, 'iat'=>$now, 'exp'=>$now+HOTEL_JWT_TTL,
        'jti'=>bin2hex(random_bytes(16))
    ], JSON_THROW_ON_ERROR));
    $data=$header.'.'.$payload;
    return $data.'.'.hotelJwtBase64Url(hash_hmac('sha256',$data,hotelJwtSecret(),true));
}

function hotelJwtVerify(string $token): ?array {
    if (strlen($token)>4096) return null;
    $parts=explode('.',$token);
    if (count($parts)!==3) return null;
    [$h,$p,$s]=$parts;
    $headerJson=hotelJwtDecodePart($h);
    $payloadJson=hotelJwtDecodePart($p);
    $sig=hotelJwtDecodePart($s);
    if ($headerJson===null || $payloadJson===null || $sig===null || strlen($sig)!==32) return null;
    $header=json_decode($headerJson,true);
    $claims=json_decode($payloadJson,true);
    if (!is_array($header) || $header!==['alg'=>'HS256','typ'=>'JWT'] || !is_array($claims)) return null;
    $expected=hash_hmac('sha256',$h.'.'.$p,hotelJwtSecret(),true);
    if (!hash_equals($expected,$sig)) return null;
    $now=time();
    if (($claims['iss']??null)!=='greenleaf-hms' || ($claims['aud']??null)!=='greenleaf-hms-web'
        || !is_string($claims['sub']??null) || !preg_match('/\A[1-9][0-9]*\z/D',$claims['sub'])
        || !is_string($claims['role']??null) || !in_array($claims['role'],['admin','customer'],true)
        || !is_int($claims['iat']??null) || !is_int($claims['exp']??null)
        || $claims['iat']>$now || $claims['exp']<=$now || $claims['exp']-$claims['iat']!==HOTEL_JWT_TTL
        || !is_string($claims['jti']??null) || !preg_match('/\A[a-f0-9]{32}\z/D',$claims['jti'])) return null;
    return $claims;
}
