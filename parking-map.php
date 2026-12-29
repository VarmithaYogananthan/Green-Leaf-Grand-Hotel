<?php if(!isset($taken)) return; ?>
<style>
#leafLot{font:14px/1.5 system-ui;color:var(--maroon);background:#fbf3ef;border:1px solid var(--line);padding:16px;border-radius:18px;margin:16px 0}
#leafLot header{position:static;display:flex;background:transparent;color:inherit;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;padding:0;box-shadow:none}
#leafLot h3{margin:0;font:700 22px Georgia;color:var(--maroon)}
#leafLot select,#leafLot .angle{width:auto;margin:0;padding:8px 12px;background:white;color:var(--maroon);border:1px solid #cfb9ae;border-radius:8px;font:600 14px system-ui}
#leafLot .counts{margin:8px 0;font-weight:700}
#leafLot .viewport{overflow:auto;padding:12px 0 22px}
#leafLot .deck{position:relative;min-width:530px;margin:32px auto 24px;background:#293a42;border-radius:6px;box-shadow:0 7px #14252d,0 12px 16px #10241b33;transform:perspective(1100px) rotateX(29deg) scale(.91);transform-style:preserve-3d}
#leafLot .flat{transform:none;box-shadow:none}
#leafLot .bays{display:grid;grid-template-columns:repeat(11,1fr);height:40px;align-items:center;text-align:center;color:white}
#leafLot .deck button{width:auto;padding:0;margin:0 2px;height:36px;border-radius:5px;font:700 13px system-ui;border:1px solid #ffffff44;opacity:1;color:white;cursor:pointer;background:#11785d;box-shadow:0 3px #045440}
#leafLot .deck button:disabled{cursor:default;background:#586970;box-shadow:none}
#leafLot .deck button.busy{background:repeating-linear-gradient(135deg,#8a4243 0 6px,#753031 6px 11px);text-decoration:line-through}
#leafLot .deck button[aria-pressed=true]{background:#ffcf6a;color:#34220a;box-shadow:0 5px #ad771e;transform:translateZ(5px)}
#leafLot .road{height:24px;background:repeating-linear-gradient(90deg,#ffffff44 0 12px,transparent 12px 24px) center/100% 1px no-repeat}
#leafLot svg{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
#leafLot .gate,#leafLot .hotel{position:absolute;color:var(--maroon);font-weight:800;font-size:12px;letter-spacing:1px}
#leafLot .gate{top:calc(100% + 8px);left:1%}
#leafLot .hotel{top:-27px;right:2%}
#leafLot output{display:block;background:var(--maroon);color:white;padding:12px;border-radius:8px;font-weight:bold}
#leafLot small{display:block;margin:8px 0;color:var(--muted);font-size:13px}
</style>
<section id="leafLot" data-busy="<?=h(json_encode(array_values($taken)))?>">
<header><h3>Choose your parking space</h3><button type="button" class="angle">Top view</button></header>
<div class="counts" aria-live="polite"></div>
<small class="parking-updates" role="status">Parking availability updates automatically.</small>
<label>Vehicle <select name="vehicle"><?php foreach(['car','auto','van','bike'] as $v): ?><option value="<?=$v?>" <?=$vehicle===$v?'selected':''?>><?=ucfirst($v)?></option><?php endforeach ?></select></label>
<input type="hidden" name="bay" value="<?=h($bay)?>">
<small>B01–20 · Bikes only &nbsp; / &nbsp; P01–30 · Cars, autos &amp; vans</small>
<small>Green · Free &nbsp; Gold · Selected &nbsp; Striped · Taken &nbsp; Grey · Other zone</small>
<div class="viewport"><div class="deck"></div></div>
<output aria-live="polite"></output>
<small>Illustrative layout · Availability uses assigned spaces for your dates. Spaces are released when checkout is completed or a hold expires. Older unassigned bookings and walk-ins may not appear. One space per booking. Scroll sideways on mobile.</small>
<noscript>Next available space will be assigned at checkout.</noscript>
</section>
<script src="parking-map.js?v=2"></script>
