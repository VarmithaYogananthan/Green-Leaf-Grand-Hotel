<?php
declare(strict_types=1);
require_once __DIR__.'/greenleaf_staff_portal.php';

function glManagerEnabled(PDO $pdo,int $staffId): bool {
    try{$q=$pdo->prepare("SELECT enabled FROM gl_manager_access WHERE staff_id=?");$q->execute([$staffId]);return (int)$q->fetchColumn()===1;}
    catch(Throwable $e){return false;} // Fail closed if migration has not run.
}
function glManagerCurrent(PDO $pdo): ?array {
    if(empty($_SESSION['gl_staff_auth'])||!glStaffTransport())return null;
    $staff=glStaffCurrent($pdo);
    if(!$staff||$staff['must_change_password']||!glManagerEnabled($pdo,(int)$staff['id']))return null;
    return ['id'=>(int)$staff['id'],'name'=>$staff['full_name'],'role'=>'manager','staff_code'=>$staff['staff_code']];
}
function glStaffLanding(PDO $pdo,int $staffId): string {
    return glManagerEnabled($pdo,$staffId)?'manager_dashboard.php':'staff_dashboard.php';
}
function requireHotelOperator(): array {
    global $pdo;
    if(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION)return requireAdmin();
    if(!glStaffPortalEnabled()){unset($_SESSION['gl_staff_auth']);http_response_code(403);exit('Staff and manager dashboards are currently disabled.');}
    $u=guest();
    $manager=glManagerCurrent($pdo);
    if($manager){glStaffHeaders();$GLOBALS['glManagerActor']=$manager;return $manager;}
    if($u||!empty($_SESSION['gl_staff_auth'])){http_response_code(403);exit('Administrator or authorized manager only.');}
    redirect('login.php?portal=staff');
}
function glManagerActor(): ?array {return $GLOBALS['glManagerActor']??null;}
function glOperatorHome(array $operator): string {return $operator['role']==='manager'?'manager_dashboard.php':'admin_dashboard.php';}
function glOperatorHeader(string $title,array $operator): void {
    if($operator['role']==='manager')glStaffPortalHeader($title,true);else uiHeader($title);
}
function glManagerGrant(PDO $pdo,int $id,int $adminId,bool $enabled,bool $onlyIfMissing=false): void {
    $pdo->beginTransaction();
    try{
        $staff=glStaffLock($pdo,$id);
        if($enabled){
            if($staff['employment_status']!=='active')throw new DomainException('Only active staff may receive manager access.');
            $q=$pdo->prepare("SELECT COUNT(*) FROM hms_staff_services WHERE staff_id=? AND service_name='management'");$q->execute([$id]);
            if(!$q->fetchColumn())throw new DomainException('Assign the Management department before granting manager access.');
            $q=$pdo->prepare('SELECT enabled FROM gl_staff_accounts WHERE staff_id=? FOR UPDATE');$q->execute([$id]);
            if(!(int)$q->fetchColumn())throw new DomainException('Enable the staff login first.');
        }
        $q=$pdo->prepare('SELECT enabled FROM gl_manager_access WHERE staff_id=? FOR UPDATE');$q->execute([$id]);$existing=$q->fetchColumn();
        if($onlyIfMissing&&$existing!==false){$pdo->commit();return;}
        $pdo->prepare('INSERT INTO gl_manager_access(staff_id,enabled,changed_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),changed_by=VALUES(changed_by)')->execute([$id,$enabled?1:0,$adminId]);
        audit($adminId,null,$enabled?'manager_access_granted':'manager_access_revoked','Staff #'.$id);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
