<?php
// Shared radio-based rating control. The server still verifies 1–5 and booking ownership.
$ratingLabels=[1=>'Poor',2=>'Fair',3=>'Good',4=>'Very good',5=>'Excellent'];
?>
<fieldset class="gl-review-rating">
    <legend>How was your experience?</legend>
    <div class="gl-star-picker" aria-describedby="gl-rating-help">
        <?php foreach($ratingLabels as $stars=>$description):?>
            <label class="gl-star-choice" title="<?=$stars?> / 5 · <?=h($description)?>">
                <input type="radio" name="rating" value="<?=$stars?>" required <?=($rating??0)===$stars?'checked':''?> aria-label="<?=$stars?> <?=$stars===1?'star':'stars'?> – <?=h($description)?>">
                <span aria-hidden="true">★</span><small aria-hidden="true"><?=$stars?></small>
            </label>
        <?php endforeach;?>
    </div>
    <p class="gl-rating-help" id="gl-rating-help">Select 1 star (poor) to 5 stars (excellent).</p>
</fieldset>
