-- Migration 039: blog categories (the tabs on /blog: AI Driven, ERP Solutions, Ecommerce)
-- You don't need to run this by hand: the site adds the column itself the
-- first time /blog or Admin → Blogs loads (blog_ensure_category_column() in
-- includes/bootstrap.php). Kept here as the record of the change.
-- The list of categories lives in BLOG_CATEGORIES in includes/bootstrap.php;
-- '' means no category (the post shows under All Blogs only).

ALTER TABLE blogs
  ADD COLUMN category VARCHAR(40) NOT NULL DEFAULT '' AFTER excerpt,
  ADD KEY idx_blog_category (category);
