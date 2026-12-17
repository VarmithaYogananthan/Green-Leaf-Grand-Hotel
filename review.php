<?php require __DIR__.'/config.php';$u=requireGuest();$id=(int)($_GET['id']??$_POST['booking_id']??0);$b=viewBooking($id);
if ($b['status']!=='completed' || (int)$b['user_id']!==(int)$u['id']) errorPage('Review unavailable','Reviews are available only after your completed stay and checkout.',403);
$q=$pdo->prepare('SELECT id FROM hms_reviews WHERE booking_id=?');$q->execute([$id]);if($q->fetch())errorPage('Already reviewed','Only one review per completed booking is allowed.');
$error='';if($_SERVER['REQUEST_METHOD']==='POST'){
 verifyCsrf();$rating=(int)($_POST['rating']??0);$comment=input('comment',2000);
 if($rating<1||$rating>5||strlen($comment)<5)$error='Choose 1–5 stars and write at least 5 characters.';
 else try{$pdo->prepare('INSERT INTO hms_reviews(booking_id,user_id,room_id,rating,comment) VALUES(?,?,?,?,?)')->execute([$id,$u['id'],$b['room_id'],$rating,$comment]);flash('Thanks for your verified-stay review.','success');redirect('booking_details.php?id='.$id);}catch(PDOException $e){$error='Review already submitted.';}
}
uiHeader('Review your stay');?>
<section class="panel" style="max-width:650px;margin:auto"><h1>Review <?=h($b['room_name'])?></h1><?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?><form method="post"><?=csrfInput()?><input type="hidden" name="booking_id" value="<?=$id?>"><label>Rating<select name="rating"><option value="5">5 stars</option><option value="4">4 stars</option><option value="3">3 stars</option><option value="2">2 stars</option><option value="1">1 star</option></select></label><label>Your experience<textarea name="comment" maxlength="2000" required></textarea></label><button>Submit review</button></form></section><?php uiFooter();?>
