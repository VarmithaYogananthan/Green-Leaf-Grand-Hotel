<?php
require __DIR__.'/config.php';
$property=glProperty();
$hasLocation=$property['map']!=='';
$mapLink=$hasLocation?'https://www.google.com/maps/search/?api=1&query='.rawurlencode($property['map']):'';
$mapUrl=$hasLocation?'https://www.google.com/maps?q='.rawurlencode($property['map']).'&output=embed':'';
uiHeader('Contact Us');
?>
<section class="contact-heading"><span class="gl-eyebrow"><?=h($property['name'])?></span><h1>Contact reception</h1><p>Questions about rooms, reservations or your stay? We are here to help.</p></section>
<div class="contact-layout">
    <section class="panel contact-details">
        <h2>Property information</h2>
        <?php foreach(['address'=>'Address','location'=>'Location','hours'=>'Opening hours'] as $key=>$label):if($property[$key]==='')continue;?>
        <p><strong><?=h($label)?></strong><br><?=h($property[$key])?></p>
        <?php endforeach;?>
        <?php foreach(['phone'=>'Mobile','landline'=>'Landline'] as $key=>$label):if($property[$key]==='')continue;?>
        <p><strong><?=h($label)?></strong><br><a href="<?=h(glPhoneHref($property[$key]))?>"><?=h($property[$key])?></a></p>
        <?php endforeach;?>
        <?php if($property['email']):?><p><strong>Email</strong><br><a href="mailto:<?=h($property['email'])?>"><?=h($property['email'])?></a></p><?php endif;?>
        <?php if(!$property['phone']&&!$property['landline']&&!$property['email']):?><p class="alert">The property has not published reception contact details yet.</p><?php endif;?>
        <div class="actions"><a class="btn" href="rooms.php">Browse rooms</a><?php if(guest()):?><a class="btn muted" href="guest_requests.php">Guest services</a><?php endif;?></div>
    </section>
    <section class="panel contact-map-panel">
        <h2>Find us</h2>
        <?php if(!$hasLocation):?>
        <img class="gl-contact-photo" src="gl-gallery/lobby.webp" alt="Illustrative hotel reception" loading="lazy"><p class="small">The property has not configured its verified map location.</p>
        <?php else:?>
        <iframe class="contact-map" title="Hotel location on Google Maps" src="<?=h($mapUrl)?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
        <p><a class="btn muted" href="<?=h($mapLink)?>" target="_blank" rel="noopener noreferrer">Open Google Maps ↗</a></p>
        <?php endif;?>
    </section>
</div>
<?php uiFooter(); ?>
