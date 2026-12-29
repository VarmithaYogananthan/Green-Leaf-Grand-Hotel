<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/parking-bays.php';
header('Cache-Control: no-store, private');
header('Content-Type: application/json; charset=UTF-8');
$user=guest();
$flow=$_SESSION['booking_flow']??null;
if(!$user||$user['role']!=='customer'||!is_array($flow)||(int)($flow['user_id']??0)!==(int)$user['id']){
    http_response_code(403);echo '{"error":"Booking session required"}';exit;
}
try{
    $start=$flow['check_in']??'';$end=$flow['check_out']??'';
    if(!is_string($start)||!is_string($end))throw new DomainException('Invalid stay.');
    validateDates($start,$end);
    if(!includesParking(servicesForIds((array)($flow['services']??[]))))throw new DomainException('Parking not selected.');
    echo json_encode(['taken'=>parkingTaken($start,$end)],JSON_THROW_ON_ERROR);
}catch(DomainException $e){http_response_code(400);echo '{"error":"Parking unavailable for this stay"}';}
catch(Throwable $e){error_log('Parking availability: '.$e->getMessage());http_response_code(503);echo '{"error":"Parking temporarily unavailable"}';}
