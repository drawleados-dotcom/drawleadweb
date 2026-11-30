-- Migration 037 — Marketing & Growth landing page
-- Run this via admin/run-migrations.php (recommended) or paste into
-- phpMyAdmin if you prefer to apply it manually.
--
-- Adds the Marketing & Growth landing page at /marketing-growth, rendered by
-- templates/marketing-growth-body.php (styles /assets/mgrowth.css, script
-- /assets/mgrowth.js, on top of the home page's home10.css and home10.js).
-- Published but not in the menu: add it from Admin → Menu when ready.

INSERT IGNORE INTO pages (name, slug, meta_title, meta_description, template) VALUES
 ('Marketing & Growth', '/marketing-growth',
   'Performance Marketing, SEO & Lead Generation | Drawlead',
   'Performance marketing, SEO, AEO and GEO, lead generation, conversion optimization and marketing analytics, connected into one growth engine around your business goals. Talk to Drawlead.',
   'marketing-growth');
