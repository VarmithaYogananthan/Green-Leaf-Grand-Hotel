<?php
const GL_ADMIN_SESSION = true;
 require __DIR__.'/config.php';$admin=requireAdmin();$ref=trim((string)($_GET['ref']??''));$b=null;
if($ref!==''){$q=$pdo->prepare('SELECT b.*,r.room_number FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id WHERE b.reference=?');$q->execute([$ref]);$b=$q->fetch()?:null;}
uiHeader('Reception reservation lookup');?>
<?php $glAdminPage='gl-reception'; require __DIR__.'/greenleaf_admin_shell.php'; ?>

<section class="panel"><h1>Reception booking verification</h1><form method="get"><label>Enter booking reference<input name="ref" maxlength="36" value="<?=h($ref)?>" required></label><button>Look up</button></form><?php if($ref!==''&&!$b):?><div class="alert error">Booking not found.</div><?php elseif($b):?><h2><?=h($b['reference'])?></h2><p>Room: <?=h($b['room_number'])?> · Status: <?=h($b['status'])?> · Check-in: <?=h($b['check_in'])?> · Check-out: <?=h($b['check_out'])?></p><p>Check identity at reception before releasing room key. Payment and check-in remain controlled by existing admin booking actions.</p><?php endif;?></section></div></div><script src="greenleaf_admin_tools.js?v=2" defer></script>
<?php uiFooter();
