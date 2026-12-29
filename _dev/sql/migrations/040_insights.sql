-- Migration 040: Insights (articles and demo pages) and the public API
-- Run it from Admin → Migrations ("Run Migration 040"), which also adds the
-- Insights links to the header menu and footer. Kept here as the record of the
-- change; the source is insights_migration_statements() in includes/insights.php.
-- All DATETIME values are UTC.

CREATE TABLE IF NOT EXISTS insight_uploads (
  id            CHAR(32)     NOT NULL PRIMARY KEY,
  kind          VARCHAR(10)  NOT NULL,
  filename      VARCHAR(190) NOT NULL,
  size          INT          NOT NULL DEFAULT 0,
  status        VARCHAR(10)  NOT NULL DEFAULT 'pending',
  token_hash    CHAR(64)     NOT NULL,
  path          VARCHAR(255) NOT NULL DEFAULT '',
  width         INT          NOT NULL DEFAULT 0,
  height        INT          NOT NULL DEFAULT 0,
  error         VARCHAR(300) NOT NULL DEFAULT '',
  api_key_id    INT          NULL,
  user_id       INT          NULL,
  created_at    DATETIME     NOT NULL,
  expires_at    DATETIME     NOT NULL,
  KEY idx_cleanup (kind, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS insights (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  type               VARCHAR(10)  NOT NULL DEFAULT 'article',
  title              VARCHAR(190) NOT NULL,
  slug               VARCHAR(160) NOT NULL,
  summary            VARCHAR(400) NOT NULL DEFAULT '',
  body_html          MEDIUMTEXT   NULL,
  file_upload_id     CHAR(32)     NULL,
  cover_upload_id    CHAR(32)     NULL,
  cover_alt          VARCHAR(190) NOT NULL DEFAULT '',
  category           VARCHAR(60)  NOT NULL DEFAULT '',
  tags               VARCHAR(500) NOT NULL DEFAULT '',
  author             VARCHAR(120) NOT NULL DEFAULT '',
  language           CHAR(2)      NOT NULL DEFAULT 'en',
  status             VARCHAR(10)  NOT NULL DEFAULT 'draft',
  publish_at         DATETIME     NULL,
  first_published_at DATETIME     NULL,
  meta_title         VARCHAR(190) NOT NULL DEFAULT '',
  meta_description   VARCHAR(320) NOT NULL DEFAULT '',
  focus_keyword      VARCHAR(190) NOT NULL DEFAULT '',
  canonical_url      VARCHAR(255) NOT NULL DEFAULT '',
  og_title           VARCHAR(190) NOT NULL DEFAULT '',
  og_description     VARCHAR(320) NOT NULL DEFAULT '',
  og_image_upload_id CHAR(32)     NULL,
  robots_index       VARCHAR(10)  NOT NULL DEFAULT 'index',
  views              INT          NOT NULL DEFAULT 0,
  demo_views         INT          NOT NULL DEFAULT 0,
  created_at         DATETIME     NOT NULL,
  updated_at         DATETIME     NOT NULL,
  deleted_at         DATETIME     NULL,
  UNIQUE KEY uniq_slug (slug),
  KEY idx_public (status, deleted_at, publish_at),
  KEY idx_file (file_upload_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_keys (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  key_hint     VARCHAR(24)  NOT NULL,
  key_hash     CHAR(64)     NOT NULL,
  scopes       VARCHAR(190) NOT NULL,
  created_by   INT          NULL,
  created_at   DATETIME     NOT NULL,
  last_used_at DATETIME     NULL,
  revoked_at   DATETIME     NULL,
  UNIQUE KEY uniq_hash (key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_idempotency (
  api_key_id    INT          NOT NULL,
  idem_key      VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  request_hash  CHAR(64)     NOT NULL,
  response_code SMALLINT     NULL,
  response_body MEDIUMTEXT   NULL,
  created_at    DATETIME     NOT NULL,
  PRIMARY KEY (api_key_id, idem_key),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_rate_limits (
  bucket       VARCHAR(80) NOT NULL,
  window_start INT         NOT NULL,
  hits         INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS insight_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at  DATETIME     NOT NULL,
  actor_type  VARCHAR(10)  NOT NULL,
  actor_id    INT          NULL,
  actor_name  VARCHAR(120) NOT NULL DEFAULT '',
  action      VARCHAR(40)  NOT NULL,
  insight_id  INT          NULL,
  http_status SMALLINT     NULL,
  detail      VARCHAR(500) NOT NULL DEFAULT '',
  ip          VARCHAR(45)  NOT NULL DEFAULT '',
  KEY idx_created (created_at),
  KEY idx_insight (insight_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
