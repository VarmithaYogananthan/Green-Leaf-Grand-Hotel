-- Optional sample inventory for a fresh development database after schema.sql.
-- Do not import over an existing hotel. No real people or reservations.
START TRANSACTION;
INSERT INTO hms_rooms(room_number,room_name,room_type,description,image_path,max_guests,price_per_night) VALUES
 ('101','Single Non-AC - 101','Single Non-AC','Single Non-AC on floor 1 for up to 1 guest.','single-non-ac.jpg',1,3500),
 ('102','Single Non-AC - 102','Single Non-AC','Single Non-AC on floor 1 for up to 1 guest.','single-non-ac.jpg',1,3500),
 ('103','Single Non-AC - 103','Single Non-AC','Single Non-AC on floor 1 for up to 1 guest.','single-non-ac.jpg',1,3500),
 ('104','Single Non-AC - 104','Single Non-AC','Single Non-AC on floor 1 for up to 1 guest.','single-non-ac.jpg',1,3500),
 ('105','Single Non-AC - 105','Single Non-AC','Single Non-AC on floor 1 for up to 1 guest.','single-non-ac.jpg',1,3500),
 ('106','Single AC - 106','Single AC','Single AC on floor 1 for up to 1 guest.','single-ac.jpg',1,5000),
 ('107','Single AC - 107','Single AC','Single AC on floor 1 for up to 1 guest.','single-ac.jpg',1,5000),
 ('201','Double Non-AC - 201','Double Non-AC','Double Non-AC on floor 2 for up to 2 guests.','double-non-ac.jpg',2,4500),
 ('202','Double AC - 202','Double AC','Double AC on floor 2 for up to 2 guests.','double-ac.jpg',2,6500),
 ('203','Family Non-AC - 203','Family Non-AC','Family Non-AC on floor 2 for up to 4 guests.','family-non-ac.jpg',4,8000),
 ('204','Family AC - 204','Family AC','Family AC on floor 2 for up to 4 guests.','family-ac.jpg',4,11000),
 ('301','Master Bedroom - 301','Master Bedroom','Master Bedroom on floor 3 for up to 2 guests.','master-bedroom.jpg',2,12000),
 ('302','Deluxe Room - 302','Deluxe Room','Deluxe Room on floor 3 for up to 2 guests.','deluxe-room.jpg',2,15000),
 ('303','Guest Room - 303','Guest Room','Guest Room on floor 3 for up to 2 guests.','guest-room.jpg',2,6000);
UPDATE hms_services SET price=CASE code
 WHEN 'pool' THEN 1000 WHEN 'parking' THEN 0 WHEN 'spa' THEN 3500 WHEN 'gym' THEN 750
 WHEN 'breakfast' THEN 1000 WHEN 'lunch' THEN 1500 WHEN 'dinner' THEN 2000 END,
 billing_unit=CASE WHEN code IN ('spa','parking') THEN 'per_booking' ELSE 'per_night' END,is_active=1
 WHERE code IN ('pool','parking','spa','gym','breakfast','lunch','dinner');
COMMIT;

