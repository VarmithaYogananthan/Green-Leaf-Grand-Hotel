<?php
declare(strict_types=1);
require dirname(__DIR__).'/property-profile.php';
function checkProfile(bool $test,string $name):void{if(!$test)throw new RuntimeException($name);}
$default=glPropertyProfile([]);
checkProfile($default['name']==='Green Leaf Grand','brand default retained');
foreach(['phone','landline','email','address','map'] as $key)checkProfile($default[$key]==='','no sample contact information: '.$key);
$configured=glPropertyProfile(['hotel_name'=>' Sample Property ','hotel_contact_phone'=>'+94 21 555 0100','hotel_contact_email'=>'reservations@example.invalid','hotel_map_query'=>'Verified hotel pin']);
checkProfile($configured['name']==='Sample Property','configurable display name');
checkProfile($configured['phone']==='+94 21 555 0100'&&glPhoneHref($configured['phone'])==='tel:+94215550100','configured telephone');
checkProfile($configured['email']==='reservations@example.invalid','email is retained');
checkProfile($configured['map']==='Verified hotel pin','configured pin');
$bad=glPropertyProfile(['hotel_contact_phone'=>'invalid','hotel_contact_email'=>'bad address','hotel_contact_landline'=>['unexpected'],'hotel_name'=>['bad']]);
checkProfile($bad['phone']===''&&$bad['landline']===''&&$bad['email']===''&&$bad['name']==='Green Leaf Grand','invalid contacts are not published');
echo "Property profile tests passed.\n";
