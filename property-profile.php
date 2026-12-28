<?php
declare(strict_types=1);

// One source of truth for public property contact information.
// Unknown details are left blank rather than sending guests to sample contacts.
function glPropertyProfile(array $settings): array {
    $read=static fn(string $k):string=>trim(is_string($settings[$k]??null)?$settings[$k]:'');
    $name=$read('hotel_name')?:'Green Leaf Grand';
    $phone=$read('hotel_contact_phone');
    $landline=$read('hotel_contact_landline');
    $email=$read('hotel_contact_email');
    $validPhone=static function(string $p):string {
        $digits=preg_replace('/[^+0-9]/','',$p);
        return preg_match('/^(?:\+?[0-9]{7,15})$/D',$digits??'')?$p:'';
    };
    return [
        'name'=>$name,'address'=>$read('hotel_contact_address'),
        'location'=>$read('hotel_contact_location'),
        'phone'=>$validPhone($phone),'landline'=>$validPhone($landline),
        'email'=>filter_var($email,FILTER_VALIDATE_EMAIL)?$email:'',
        'hours'=>$read('hotel_opening_hours'),'map'=>$read('hotel_map_query'),
    ];
}
function glPhoneHref(string $phone):string { return 'tel:'.preg_replace('/[^+0-9]/','',$phone); }
function glProperty():array {global $cfg;return glPropertyProfile($cfg);}
