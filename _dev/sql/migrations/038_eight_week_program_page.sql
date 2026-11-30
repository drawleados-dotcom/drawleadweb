-- Migration 038 — 8-Week Business Implementation Program page
-- Run this via admin/run-migrations.php (recommended) or paste into
-- phpMyAdmin if you prefer to apply it manually.
--
-- Adds the program page at /8-week-program, rendered by
-- templates/eight-week-program-body.php (styles /assets/ewk.css, script
-- /assets/ewk.js, on top of the home page's home10.css and home10.js).
-- Published but not in the menu: add it from Admin → Menu when ready.

INSERT IGNORE INTO pages (name, slug, meta_title, meta_description, template) VALUES
 ('8-Week Implementation Program', '/8-week-program',
   '8-Week Business Implementation Program | Drawlead',
   'A structured 8-week program to audit your operations, redesign workflows, engineer connected business systems, train your teams and go live. Book a business strategy call with Drawlead.',
   'eight-week-program');
