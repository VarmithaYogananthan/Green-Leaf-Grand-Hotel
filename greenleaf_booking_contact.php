<?php
declare(strict_types=1);
// Contact and stay details are collected together once; subsequent steps read the server-side snapshot.
function glContactInputs(array $input,array $user,array $previous=[]): array {
    $accountEmail=trim((string)$user['email']);
    $pick=static fn(string $key,string $default):string=>array_key_exists($key,$input)?(is_string($input[$key])?trim($input[$key]):''):$default;
    return [
        'name'=>$pick('contact_name',(string)($previous['name']??$user['name'])),
        'email'=>filter_var($accountEmail,FILTER_VALIDATE_EMAIL)?$accountEmail:$pick('contact_email',(string)($previous['email']??'')),
        'phone'=>$pick('contact_phone',(string)($previous['phone']??$user['phone']??'')),
    ];
}
function glValidateContact(array $contact): array {
    if(strlen($contact['name'])<2||strlen($contact['name'])>160||preg_match('/[[:cntrl:]]/',$contact['name']))throw new DomainException('Enter your full name for this booking.');
    if(!filter_var($contact['email'],FILTER_VALIDATE_EMAIL)||strlen($contact['email'])>190)throw new DomainException('Enter a valid receipt email.');
    $number=preg_replace('/[\s().-]+/','',$contact['phone']);
    if(preg_match('/^7[0-9]{8}$/D',$number))$number='0'.$number;
    if(str_starts_with($number,'00'))$number='+'.substr($number,2);
    $phone=customerPhone($number);
    if(!$phone)throw new DomainException('Enter a valid mobile number, for example 0771234567.');
    $contact['phone']=$phone;
    return $contact;
}
