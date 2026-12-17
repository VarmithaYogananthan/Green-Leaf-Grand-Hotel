<?php require __DIR__.'/config.php';$u=requireGuest();$id=(int)($_GET['id']??$_POST['booking_id']??0);$b=viewBooking($id);
if($b['status']!=='completed'||(int)$b['user_id']!==(int)$u['id'])errorPage('Review unavailable','Only after checkout of your own stay.',403);
$q=$pdo->prepare('SELECT id FROM hms_hotel_reviews WHERE booking_id=?');$q->execute([$id]);if($q->fetch())errorPage('Already reviewed','One hotel-wide review per completed stay.');$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verifyCsrf();$rating=(int)($_POST['rating']??0);$comment=input('comment',2000);
 if($rating<1||$rating>5||strlen($comment)<5)$error='Choose 1–5 stars and enter at least 5 characters.';
 else try{$pdo->prepare('INSERT INTO hms_hotel_reviews(booking_id,user_id,rating,comment) VALUES(?,?,?,?)')->execute([$id,$u['id'],$rating,$comment]);flash('Hotel review received.','success');redirect('booking_details.php?id='.$id);}catch(PDOException $e){$error='Review could not be saved.';}
}
uiHeader('Overall hotel review');?>
<section class="panel"><h1>Review Green Leaf Grand overall</h1><p>Reception, staff, food, amenities and your overall stay.</p><?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?><form method="post"><?=csrfInput()?><input type="hidden" name="booking_id" value="<?=$id?>"><label>Stars<select name="rating"><?php for($n=5;$n>=1;$n--):?><option value="<?=$n?>"><?=$n?> stars</option><?php endfor;?></select></label><label>Your review<textarea name="comment" maxlength="2000" minlength="5" required></textarea></label><button>Submit overall hotel review</button></form></section><?php uiFooter();
