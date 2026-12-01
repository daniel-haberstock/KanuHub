ALTER TABLE boat_damages DROP COLUMN damage_category, DROP COLUMN photo_path;
ALTER TABLE trips DROP COLUMN boat_type_custom, DROP COLUMN boat_seats_custom;
ALTER TABLE boat_reservations DROP INDEX idx_boat_interval;
