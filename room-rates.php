<?php
declare(strict_types=1);
const GL_ADMIN_SESSION = true;
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
$admin=requireAdmin();
$suggestions=['single non-ac'=>3500,'single ac'=>5000,'double non-ac'=>4500,'double ac'=>6500,'family non-ac'=>8000,'family ac'=>11000,'master bedroom'=>12000,'deluxe room'=>15000,'guest room'=>6000];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    try {
        $ids=$_POST['apply']??[];
        if (!is_array($ids) || !$ids || count($ids)>150) throw new DomainException('Select between 1 and 150 rooms.');
        $pdo->beginTransaction();
        $read=$pdo->prepare('SELECT price_per_night,room_number FROM hms_rooms WHERE is_active=1 AND id=? FOR UPDATE');
        $write=$pdo->prepare('UPDATE hms_rooms SET price_per_night=? WHERE id=?');
        foreach($ids as $id){
            if(!is_string($id)||!ctype_digit($id)) throw new DomainException('Invalid room number.');
            $new=$_POST['rate'][$id]??null;
            if(!is_string($new)||!preg_match('/^[1-9][0-9]{0,6}(?:[.][0-9]{1,2})?$/D',$new)) throw new DomainException('Enter a positive rate for every selected room.');
            $read->execute([$id]);$row=$read->fetch();
            if(!$row || (string)$row['price_per_night']!==($_POST['before'][$id]??null)) throw new DomainException('A rate changed. Review the latest prices and try again.');
            $write->execute([$new,$id]);
            audit((int)$admin['id'],null,'room_rate','Room '.$row['room_number'].' LKR '.$row['price_per_night'].' to '.$new);
        }
        $pdo->commit();flash('Selected nightly rates saved. Existing reservations are unchanged.','success');
    }catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());flash($e instanceof DomainException?$e->getMessage():'Could not save rates. No changes made.','error');
    }
    redirect('room-rates.php');
}
uiHeader('Room rates');
?>
<?php $glAdminPage='gl-rooms'; require __DIR__.'/greenleaf_admin_shell.php'; ?>

<section class="panel"><a href="admin_dashboard.php">← Management</a>
<h1>Nightly rates</h1><p>Compare your current LKR prices with editable suggestions. Only ticked rooms will change for new bookings.</p>
<form method="post"><?=csrfInput()?>
<div style="overflow:auto"><table><thead><tr><th>Apply</th><th>Room</th><th>Current</th><th>Suggested / new rate (LKR)</th></tr></thead><tbody>
<?php foreach($pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY room_number') as $r): $id=(int)$r['id']; ?>
<tr><td><input type="checkbox" name="apply[]" value="<?=$id?>" aria-label="Apply rate for <?=h((string)$r['room_number'])?>"></td>
<td><?=h((string)$r['room_number'].' · '.$r['room_type'])?></td><td><?=money($r['price_per_night'])?></td>
<td><input type="hidden" name="before[<?=$id?>]" value="<?=h((string)$r['price_per_night'])?>">
<input aria-label="Rate for <?=h((string)$r['room_number'])?>" type="number" min="1" max="9999999.99" step="0.01" name="rate[<?=$id?>]" value="<?=h((string)($suggestions[glType($r)]??$r['price_per_night']))?>"></td></tr>
<?php endforeach;?></tbody></table></div><button type="submit">Save selected rates</button></form></section>
</div></div><script src="greenleaf_admin_tools.js?v=2" defer></script>
<?php uiFooter(); ?>
