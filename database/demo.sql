-- Optional illustrative rooms and prices for an EMPTY development database only.
INSERT INTO hms_rooms(room_number,room_name,room_type,description,image_path,max_guests,price_per_night) VALUES
 ('F101','Single Non-AC','Single Non-AC','Sample single room, fan and ensuite.','single-non-ac.jpg',1,3500),
 ('F102','Single AC','Single AC','Sample air-conditioned single room.','single-ac.jpg',1,5000),
 ('F103','Double Non-AC','Double Non-AC','Sample double room with fan.','double-non-ac.jpg',2,5500),
 ('F104','Double AC','Double AC','Sample air-conditioned double room.','double-ac.jpg',2,7000),
 ('F105','Family Non-AC','Family Non-AC','Sample family room.','family-non-ac.jpg',4,8500),
 ('F106','Family AC','Family AC','Sample air-conditioned family room.','family-ac.jpg',4,10500),
 ('F107','Master Bedroom','Master Bedroom','Sample spacious bedroom.','master-bedroom.jpg',2,12000),
 ('F108','Deluxe Room','Deluxe Room','Sample deluxe room.','deluxe-room.jpg',2,15000),
 ('F109','Guest Room','Guest Room','Sample guest room.','guest-room.jpg',2,6500);
UPDATE hms_services SET price=CASE code WHEN 'parking' THEN 500 WHEN 'spa' THEN 3500 WHEN 'gym' THEN 1000 WHEN 'breakfast' THEN 1000 WHEN 'lunch' THEN 1500 WHEN 'dinner' THEN 1800 END,
 billing_unit=CASE WHEN code='spa' THEN 'per_booking' ELSE 'per_night' END,is_active=1
 WHERE code IN ('parking','spa','gym','breakfast','lunch','dinner');
