-- Migration 041: a cancelled booking frees its time slot
-- Run it from Admin → Migrations (or paste it into phpMyAdmin). Back up first.
-- uniq_slot counted cancelled bookings too, so after a cancellation the calendar
-- offered the time again but every attempt to book it was refused. active_slot is
-- 1 for a confirmed booking and NULL for a cancelled one; a unique key ignores
-- NULLs, so one confirmed booking per slot is still enforced by the database.

ALTER TABLE bookings
  ADD COLUMN active_slot TINYINT(1) GENERATED ALWAYS AS (IF(status = 'confirmed', 1, NULL)) STORED,
  DROP INDEX uniq_slot,
  ADD UNIQUE KEY uniq_active_slot (booking_date, booking_time, active_slot);
