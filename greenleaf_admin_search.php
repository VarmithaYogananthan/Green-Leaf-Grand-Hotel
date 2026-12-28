<?php
declare(strict_types=1);
const GL_ADMIN_SESSION = true;
require __DIR__.'/config.php';$admin=requireAdmin();
require_once __DIR__.'/greenleaf_hr.php';
$q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,120):'';
$category=is_string($_GET['category']??null)?$_GET['category']:'all';
$page=max(1,min(100000,(int)($_GET['page']??1)));$limit=50;
$terms=preg_split('/\s+/u',$q,-1,PREG_SPLIT_NO_EMPTY)?:[];
$terms=array_slice($terms,0,12);
$sections=[
 'bookings'=>['Room bookings',"SELECT b.id AS booking_id,b.reference,b.guest_name,b.guest_email,b.guest_phone,r.room_number,r.room_name,b.check_in,b.check_out,b.guests,b.status,b.source,b.external_reference,b.created_at,b.total_amount,b.final_total FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id",'booking_id DESC','admin_booking_details.php?id=',['booking_id','reference','guest_name','guest_email','guest_phone','room_number','room_name','check_in','check_out','guests','status','source','external_reference','created_at','total_amount','final_total']],
 'rooms'=>['Rooms',"SELECT id,room_number,room_name,room_type,price_per_night,max_guests,is_active FROM hms_rooms",'id DESC','admin_dashboard.php#gl-rooms',['id','room_number','room_name','room_type','price_per_night','max_guests','is_active']],
 'staff'=>['Staff',"SELECT s.id AS staff_id,s.staff_code,s.full_name,s.job_title,s.phone,s.email,s.employment_status,(SELECT GROUP_CONCAT(ss.service_name SEPARATOR ', ') FROM hms_staff_services ss WHERE ss.staff_id=s.id) AS department,h.monthly_salary,h.start_time,h.end_time FROM hms_staff s LEFT JOIN gl_staff_profiles h ON h.staff_id=s.id",'staff_id DESC','greenleaf_staff_details.php?edit=',['staff_id','staff_code','full_name','job_title','phone','email','employment_status','department','monthly_salary','start_time','end_time']],
 'shifts'=>['Scheduled shifts',"SELECT sh.id,s.id AS staff_id,s.staff_code,s.full_name,sh.service_name,sh.starts_at,sh.ends_at,sh.shift_status,sh.work_description FROM hms_staff_shifts sh JOIN hms_staff s ON s.id=sh.staff_id",'id DESC','staff_management.php',['id','staff_id','staff_code','full_name','service_name','starts_at','ends_at','shift_status','work_description']],
 'attendance'=>['Staff attendance',"SELECT a.id,a.staff_id,s.staff_code,s.full_name,a.work_date,a.arrived_at,a.left_at FROM gl_staff_attendance a JOIN hms_staff s ON s.id=a.staff_id",'id DESC','greenleaf_payroll.php?staff_id=',['id','staff_id','staff_code','full_name','work_date','arrived_at','left_at']],
 'salary_months'=>['Monthly salary balances',"SELECT m.staff_id,s.staff_code,s.full_name,m.pay_month,m.mode,m.salary_amount,COALESCE(SUM(p.amount),0) AS paid,m.salary_amount-COALESCE(SUM(p.amount),0) AS outstanding FROM gl_salary_months m JOIN hms_staff s ON s.id=m.staff_id LEFT JOIN gl_salary_payments p ON p.staff_id=m.staff_id AND p.pay_month=m.pay_month AND p.mode=m.mode GROUP BY m.staff_id,s.staff_code,s.full_name,m.pay_month,m.mode,m.salary_amount",'pay_month DESC,staff_id DESC','greenleaf_payroll.php?staff_id=',['staff_id','staff_code','full_name','pay_month','mode','salary_amount','paid','outstanding']],
 'salary'=>['Salary payments',"SELECT p.id,p.staff_id,s.staff_code,s.full_name,p.pay_month,p.amount,p.mode,p.method,p.receipt_reference,p.paid_at FROM gl_salary_payments p JOIN hms_staff s ON s.id=p.staff_id",'id DESC','greenleaf_payroll.php?staff_id=',['id','staff_id','staff_code','full_name','pay_month','amount','mode','method','receipt_reference','paid_at']],
 'payments'=>['Customer payments',"SELECT p.id,p.booking_id,b.reference,b.guest_name,r.room_number,p.phase,p.method,p.status,p.amount,p.order_reference,p.provider_payment_id,p.created_at,p.paid_at FROM hms_payments p JOIN hms_bookings b ON b.id=p.booking_id JOIN hms_rooms r ON r.id=b.room_id",'id DESC','admin_booking_details.php?id=',['id','booking_id','reference','guest_name','room_number','phase','method','status','amount','order_reference','provider_payment_id','created_at','paid_at']],
 'demo'=>['Demo customer payments',"SELECT d.booking_id,b.reference AS booking_reference,b.guest_name,r.room_number,d.phase,d.method,d.amount,d.reference,d.created_at,d.refunded_at FROM hms_demo_payments d JOIN hms_bookings b ON b.id=d.booking_id JOIN hms_rooms r ON r.id=b.room_id",'created_at DESC,reference DESC','admin_booking_details.php?id=',['booking_id','booking_reference','guest_name','room_number','phase','method','amount','reference','created_at','refunded_at']],
 'services'=>['Activities and services',"SELECT id,code,name,price,billing_unit,is_active FROM hms_services",'id DESC','admin_dashboard.php#gl-activities',['id','code','name','price','billing_unit','is_active']],
 'rates'=>['Channel rates',"SELECT channel,discount_percent FROM hms_channel_rates",'channel','admin_dashboard.php#gl-rates',['channel','discount_percent']],
 'refunds'=>['Refunds',"SELECT f.id,p.booking_id,b.reference,f.amount,f.status,f.provider_reference,f.completed_at FROM hms_refunds f JOIN hms_payments p ON p.id=f.payment_id JOIN hms_bookings b ON b.id=p.booking_id",'id DESC','admin_booking_details.php?id=',['id','booking_id','reference','amount','status','provider_reference','completed_at']],
 'leave'=>['Staff leave requests',"SELECT l.id,s.staff_code,s.full_name,l.leave_type,l.start_date,l.end_date,l.reason,l.status,l.decision_note,l.created_at FROM gl_staff_leave_requests l JOIN hms_staff s ON s.id=l.staff_id",'id DESC','admin_operations.php?view=leave&status=all&id=',['id','staff_code','full_name','leave_type','start_date','end_date','reason','status','decision_note','created_at']],
 'requests'=>['Guest requests & complaints',"SELECT gr.id,b.reference,b.guest_name,r.room_number,gr.request_type,gr.description,gr.priority,gr.status,s.full_name AS assigned_staff,gr.public_note,gr.created_at FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id JOIN hms_rooms r ON r.id=b.room_id LEFT JOIN hms_staff s ON s.id=gr.assigned_staff_id",'id DESC','admin_operations.php?view=requests&status=all&id=',['id','reference','guest_name','room_number','request_type','description','priority','status','assigned_staff','public_note','created_at']],
 'notifications'=>['Notification records',"SELECT id,booking_id,channel,event_name,status,created_at FROM hms_notifications",'id DESC','admin_dashboard.php#gl-notifications',['id','booking_id','channel','event_name','status','created_at']]
];
if($category!=='all'&&!isset($sections[$category]))$category='all';
$results=[];$errors=[];
if($terms){
 foreach($sections as $key=>$spec){
    if($category!=='all'&&$category!==$key)continue;
    [$title,$sql,$order,$link,$cols]=$spec;
    try{
        if($key==='demo'&&function_exists('demoTable')&&!demoTable()){ $results[$key]=['count'=>0,'rows'=>[]];continue; }
        $expr="LOWER(CONCAT_WS(' ',".implode(',',array_map(fn($c)=>'COALESCE(CAST(`'.$c.'` AS CHAR),\'\')',$cols)).'))';
        $where=[];$args=[];
        foreach($terms as $term){$where[]=$expr." LIKE LOWER(?) ESCAPE '!'";$args[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%';}
        $base=' FROM ('.$sql.') AS gl_records WHERE '.implode(' AND ',$where);
        $query=$pdo->prepare('SELECT COUNT(*)'.$base);$query->execute($args);$count=(int)$query->fetchColumn();
        $offset=($category==='all'?0:($page-1)*$limit);
        $query=$pdo->prepare('SELECT *'.$base.' ORDER BY '.$order.' LIMIT '.$limit.' OFFSET '.$offset);$query->execute($args);
        $results[$key]=['count'=>$count,'rows'=>$query->fetchAll()];
    }catch(Throwable $e){error_log('Admin search '.$key.': '.$e->getMessage());$errors[$key]='Unavailable: check the related database tables.';}
 }
}
function glResultLink(string $key,string $link,array $row): string {
    if(str_starts_with($link,'admin_operations.php?'))return $link.(int)$row['id'];
    if(str_ends_with($link,'=')){
        $id=(int)($row[str_starts_with($link,'admin_booking_details')?'booking_id':'staff_id']??0);
        $link.=$id;
        if(str_starts_with($link,'greenleaf_payroll.php')&&isset($row['pay_month']))$link.='&month='.substr((string)$row['pay_month'],0,7);
        if(str_starts_with($link,'greenleaf_payroll.php')&&isset($row['work_date']))$link.='&month='.substr((string)$row['work_date'],0,7);
    }
    return $link;
}
uiHeader('Admin search');
?>
<?php $glAdminPage='search'; require __DIR__.'/greenleaf_admin_shell.php'; ?>
<p><a href="admin_dashboard.php">← Admin dashboard</a></p>
<h1>Search hotel records</h1>
<form class="panel gl-filter-row" method="get">
    <label style="flex:1">Search all fields<input type="search" name="q" value="<?=h($q)?>" placeholder="Guest, room, booking ID, staff, phone, amount, date…" required maxlength="120" autofocus></label>
    <label>Category<select name="category"><option value="all">All records</option><?php foreach($sections as $key=>$spec):?><option value="<?=h($key)?>" <?=$category===$key?'selected':''?>><?=h($spec[0])?></option><?php endforeach;?></select></label><button>Search</button>
</form>
<?php if($terms):?>
<p><strong><?=array_sum(array_column($results,'count'))?> matching records</strong> for “<?=h($q)?>”<?=$errors?' · Some categories could not be searched.':''?>.</p>
<?php foreach($sections as $key=>$spec):if(!isset($results[$key])&&!isset($errors[$key]))continue; $res=$results[$key]??null;?>
<section class="panel gl-searchable"><h2><?=h($spec[0])?><?=$res?' · '.(int)$res['count']:''?></h2>
<?php if(isset($errors[$key])):?><p class="alert error"><?=h($errors[$key])?></p>
<?php elseif(!$res['rows']):?><p>No matching records on this page.</p>
<?php else:?><div class="table-scroll"><table><thead><tr><?php foreach($spec[4] as $c):?><th><?=h(ucwords(str_replace('_',' ',$c)))?></th><?php endforeach;?><th>Open</th></tr></thead><tbody>
<?php foreach($res['rows'] as $row):?><tr><?php foreach($spec[4] as $c):?><td><?=h((string)($row[$c]??'—'))?></td><?php endforeach;?><td><a href="<?=h(glResultLink($key,$spec[3],$row))?>">View record</a></td></tr><?php endforeach;?>
</tbody></table></div>
<?php if($category==='all'&&$res['count']>$limit):?><p><a href="?<?=h(http_build_query(['q'=>$q,'category'=>$key]))?>">View all <?=$res['count']?> matches</a></p>
<?php elseif($category!=='all'&&$res['count']>$limit):?><p class="actions"><?php if($page>1):?><a class="btn muted" href="?<?=h(http_build_query(['q'=>$q,'category'=>$key,'page'=>$page-1]))?>">Previous</a><?php endif;?><span>Page <?=$page?> / <?=max(1,(int)ceil($res['count']/$limit))?></span><?php if($page*$limit<$res['count']):?><a class="btn" href="?<?=h(http_build_query(['q'=>$q,'category'=>$key,'page'=>$page+1]))?>">Next</a><?php endif;?></p><?php endif;?>
<?php endif;?></section>
<?php endforeach;else:?><p>Search by any recorded field, or enter several words to narrow down results.</p><?php endif;?>
</div></div><script src="greenleaf_admin_tools.js?v=2" defer></script>
<?php uiFooter();?>
