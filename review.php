<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$u=requireCustomer();
$id=(int)($_GET['id']??$_POST['booking_id']??0);$b=viewBooking($id);
if(($b['status']??null)!=='completed'||(int)$b['user_id']!==(int)$u['id'])errorPage('Review unavailable','Reviews are available only after your completed stay and checkout.',403);
$q=$pdo->prepare('SELECT id FROM hms_reviews WHERE booking_id=?');$q->execute([$id]);
if($q->fetch())errorPage('Already reviewed','Only one review per completed booking is allowed.');
$error='';$rating=0;$comment='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    $raw=$_POST['rating']??null;
    $rating=is_string($raw)&&preg_match('/^[1-5]$/D',$raw)?(int)$raw:0;
    $comment=is_string($_POST['comment']??null)?trim($_POST['comment']):'';
    if($rating===0||preg_match('/\A.{5,2000}\z/us',$comment)!==1)$error='Choose 1–5 stars and write a review of 5–2000 characters.';
    else try{
        $pdo->prepare('INSERT INTO hms_reviews(booking_id,user_id,room_id,rating,comment) VALUES(?,?,?,?,?)')->execute([$id,$u['id'],$b['room_id'],$rating,$comment]);
        flash('Thanks for your verified-stay review.','success');redirect('booking_details.php?id='.$id);
    }catch(PDOException $e){$error='Review could not be saved or was already submitted.';}
}
uiHeader('Review your stay');
?>
<link rel="stylesheet" href="assets/review-stars.css?v=1">
<section class="panel gl-review-panel">
    <h1>Review <?=h((string)$b['room_name'])?></h1>
    <p class="gl-review-sub">Room <?=h((string)$b['room_number'])?> · Tell us about your completed stay.</p>
    <?php if($error):?><div class="alert error" role="alert"><?=h($error)?></div><?php endif;?>
    <form method="post" action="review.php?id=<?=$id?>">
        <?=csrfInput()?><input type="hidden" name="booking_id" value="<?=$id?>">
        <?php require __DIR__.'/greenleaf_review_stars.php';?>
        <label for="gl-review-comment">Your experience</label>
        <textarea id="gl-review-comment" name="comment" maxlength="2000" minlength="5" required placeholder="What did you like? What could be improved?"><?=h(substr($comment,0,8000))?></textarea>
        <div class="gl-review-submit"><button type="submit">Submit room review</button><a href="dashboard.php">Back to my dashboard</a></div>
    </form>
</section>
<?php uiFooter();?>
