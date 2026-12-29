<?php
declare(strict_types=1);

/** Track only the active reservations opened or created in this customer session. */
function glTrackCustomerHold(?array $booking): void {
    if(PHP_SAPI==='cli'||(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION)||!$booking||
       ($_SESSION['role']??'')!=='customer'||(int)($booking['user_id']??0)!==(int)($_SESSION['user_id']??0)||
       !canConfirmAtReception($booking,time()))return;
    $id=(int)$booking['id'];
    $_SESSION['gl_customer_holds'][$id]=strtotime($booking['hold_expires_at'].' UTC');
}
function glForgetCustomerHold(int $id): void {
    unset($_SESSION['gl_customer_holds'][$id]);
    if((int)($_SESSION['payment_resume']??0)===$id)unset($_SESSION['payment_resume']);
}
function glCurrentCustomerHold(): ?array {
    $holds=$_SESSION['gl_customer_holds']??[];
    if(!is_array($holds)||!$holds)return null;
    asort($holds,SORT_NUMERIC);
    $id=array_key_first($holds);
    return ['id'=>(int)$id,'seconds'=>max(0,(int)$holds[$id]-time())];
}
/**
 * Check current checkout holds on every public request. Re-read under the existing
 * expiry transaction before ending authentication: another tab or a verified
 * gateway callback might already have confirmed the booking.
 * Old expired booking history is not a reason to log a newly signed-in user out.
 */
function glCustomerHoldGuard(): void {
    if(PHP_SAPI==='cli'||(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION)||
       ($_SESSION['role']??'')!=='customer'||empty($_SESSION['user_id']))return;
    $holds=$_SESSION['gl_customer_holds']??[];
    if(!is_array($holds))$holds=[];
    // Pick up an active checkout from the preceding WAMP releases.
    $resume=(int)($_SESSION['payment_resume']??0);
    if($resume>0&&!isset($holds[$resume]))$holds[$resume]=0;
    if(!$holds)return;
    $user=guest();
    if(!$user||$user['role']!=='customer'){
        unset($_SESSION['gl_customer_holds'],$_SESSION['payment_resume']);return;
    }
    foreach(array_keys($holds) as $id){
        $id=(int)$id;$b=booking($id);
        if(!$b||(int)$b['user_id']!==(int)$user['id']){
            glForgetCustomerHold($id);continue;
        }
        if($b['status']==='held'&&!canConfirmAtReception($b,time())){
            expireDueHolds(1,$id);
            $b=booking($id);
        }
        if($b&&$b['status']==='expired'){
            // Same customer portal only; never touch the independent admin cookie.
            $_SESSION=['gl_portal_scope'=>'public'];
            session_regenerate_id(true);
            flash('Your 30-minute room hold expired before confirmation. The room and any reserved parking were released. Please sign in to make a new booking.','error');
            header('Cache-Control: no-store, private');
            redirect('login.php');
        }
        if($b&&$b['status']==='held'&&canConfirmAtReception($b,time()))glTrackCustomerHold($b);
        else glForgetCustomerHold($id);
    }
}
