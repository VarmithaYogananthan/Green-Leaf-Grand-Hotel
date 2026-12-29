<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$u=requireCustomer();
$id=(int)($_GET['id']??$_POST['booking_id']??0);$b=viewBooking($id);
if(($b['status']??null)!=='completed'||(int)$b['user_id']!==(int)$u['id'])errorPage('Review unavailable','Only after checkout of your own stay.',403);
$q=$pdo->prepare('SELECT id FROM hms_hotel_reviews WHERE booking_id=?');$q->execute([$id]);
if($q->fetch())errorPage('Already reviewed','One hotel-wide review per completed stay.');
$error='';$rating=0;$comment='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    $raw=$_POST['rating']??null;
    $rating=is_string($raw)&&preg_match('/^[1-5]$/D',$raw)?(int)$raw:0;
    $comment=is_string($_POST['comment']??null)?trim($_POST['comment']):'';
    if($rating===0||preg_match('/\A.{5,2000}\z/us',$comment)!==1)$error='Choose 1–5 stars and write a review of 5–2000 characters.';
    else try{
        $pdo->prepare('INSERT INTO hms_hotel_reviews(booking_id,user_id,rating,comment) VALUES(?,?,?,?)')->execute([$id,$u['id'],$rating,$comment]);
        flash('Hotel review received.','success');redirect('booking_details.php?id='.$id);
    }catch(PDOException $e){$error='Review could not be saved or was already submitted.';}
}
uiHeader('Overall hotel review');
?>
<link rel="stylesheet" href="assets/review-stars.css?v=1">
<section class="panel gl-review-panel">
    <h1>Review Green Leaf Grand</h1>
    <p class="gl-review-sub">Reception, staff, food, amenities and your overall stay.</p>
    <?php if($error):?><div class="alert error" role="alert"><?=h($error)?></div><?php endif;?>
    <form method="post" action="hotel_review.php?id=<?=$id?>">
        <?=csrfInput()?><input type="hidden" name="booking_id" value="<?=$id?>">
        <?php require __DIR__.'/greenleaf_review_stars.php';?>
        <label for="gl-review-comment">Your overall review</label>
        <textarea id="gl-review-comment" name="comment" maxlength="2000" minlength="5" required placeholder="Share your hotel experience."><?=h(substr($comment,0,8000))?></textarea>
        <div class="gl-review-submit"><button type="submit">Submit hotel review</button><a href="dashboard.php">Back to my dashboard</a></div>
    </form>
</section>
<?php uiFooter();?>
