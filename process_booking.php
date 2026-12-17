<?php
require __DIR__.'/config.php';$user=requireCustomer();verifyCsrf();
try {
    $id=createBooking(['user_id'=>(int)$user['id'],'room_id'=>(int)($_POST['room_id']??0),'guest_name'=>$user['name'],'guest_email'=>$user['email'],'guest_phone'=>$user['phone'],'check_in'=>input('check_in',10),'check_out'=>input('check_out',10),'guests'=>(int)($_POST['guests']??1),'services'=>$_POST['services']??[],'source'=>'website']);
    flash('Room held for 30 minutes. Pay to confirm your booking.','success');redirect('booking_details.php?id='.$id);
} catch(Throwable $e) { if ($e instanceof DomainException) errorPage('Booking not created',$e->getMessage()); error_log($e->getMessage());errorPage('Booking failed','Unable to reserve room. If this persists, contact reception.',500); }
