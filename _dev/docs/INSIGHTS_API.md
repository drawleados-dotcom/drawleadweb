# Drawlead Insights API

Base URL: `https://drawlead.com/api/v1`

Send your key with every request: `Authorization: Bearer <key>`. Make keys in Admin → API keys.
Requests and replies are JSON. The limit is 60 requests a minute per key.

## Scopes

| Scope | Allows |
|---|---|
| `insights:read` | List and read insights |
| `insights:write` | Upload files, create and edit insights, trash drafts |
| `insights:publish` | Publish, schedule and unpublish, and trash a live or scheduled insight |

A key with `insights:write` can edit an insight that is already live, and the change shows at once.

## Endpoints

| Request | What it does |
|---|---|
| `GET /ping` | Checks the key. Returns `{ok, site, key_name, scopes}` |
| `GET /insights?status=&type=&q=&page=` | Lists insights, 20 a page: `{insights, page, pages, total, per_page}` |
| `GET /insights/{id}` | One insight, with its body |
| `POST /uploads` | Takes `{filename, content_type, size}`, returns `{upload_id, upload_url, expires_at}` |
| `PUT {upload_url}` | Sends the raw file. Works once, for 15 minutes, without a key |
| `POST /insights` | Creates an insight (a draft unless you set `status`) |
| `PATCH /insights/{id}` | Changes only the fields you send |
| `POST /insights/{id}/publish` | Publishes now |
| `POST /insights/{id}/unpublish` | Takes it off the site, back to draft |
| `DELETE /insights/{id}` | Moves it to the trash for 30 days. Restore it in the admin |

## Fields

| Field | Notes |
|---|---|
| `type` | `article` or `demo`. Required when creating |
| `title` | Required when creating |
| `slug` | Lowercase English letters, numbers and hyphens. Made from the title if left out; a title in Tamil needs one |
| `summary` | Required to publish |
| `body_html` | Required to publish an article; optional short text for a demo. Unsafe HTML is removed and `<h1>` becomes `<h2>` |
| `file_upload_id` | Demo only, required to publish it. The uploaded `.html` or `.zip` |
| `cover_upload_id`, `cover_alt` | PNG, JPG or WebP. Alt text is required with a cover |
| `category`, `author` | Text |
| `tags` | List of words |
| `language` | `en` or `ta` |
| `seo` | `{title, description, keyword, canonical, og_title, og_description, og_image_upload_id, noindex}` |
| `status` | `draft` (default), `scheduled` or `published` |
| `publish_at` | `2027-01-15T10:30` is India time; `2027-01-15T10:30:00+05:30` also works. `published` with a future time becomes `scheduled` |

FAQ block inside `body_html`. It also creates the FAQ data for Google:

```html
<div class="insight-faq"><h3>Question?</h3><p>Answer.</p><h3>Next question?</h3><p>Answer.</p></div>
```

Every insight in a reply has `id, slug, type, status, url, demo_url, preview_url, updated_at`, plus other fields such as `views`.
`preview_url` works without a login for 24 hours. Read the insight again for a fresh one.

## Uploads

- At most 25 MB per file.
- A demo is one `.html` file, or a `.zip` with `index.html` and its files: html, css, js, json, webp, png, jpg, svg, woff2, mp4.
- The zip opens with the `index.html` nearest the top, or with its only page if that has another name. Files can be in folders.
- Notes and leftovers (`.md`, `.txt`, `.map`, `.ico`, README, LICENSE, hidden files) are ignored. Any other file type is refused.
- The reply to the PUT has `preview_url` (inside the phone screen, as visitors see it) and `page_url` (the page alone).
- A zip can hold up to 500 files and 80 MB when unpacked.
- `size` must be the exact number of bytes.

`demo_url` shows the page inside a phone screen with a "Book a consultation" bar, on every device.

## Upload with one command

`_dev/tools/upload-demo.py` does all the steps, so Claude Code can upload what it makes:

```bash
security add-generic-password -U -s drawlead-insights-api -a api -w   # once; asks for the key, hidden
python3 _dev/tools/upload-demo.py organic.zip --title "Organic Store" --summary "One line about it"
```

It takes a zip, a folder or one `.html` file, and saves a draft. Add `--publish` to put it live, or `--replace ID` to swap the files of an existing demo.

## No doubles

Send an `Idempotency-Key` header (any unique text) on a POST. Repeating the same request with the same key within 24 hours returns the first reply and creates nothing new.

## Errors

```json
{"error": {"code": "slug_taken", "message": "Another insight already uses the slug \"silk-saree\". Choose another one.", "field": "slug"}}
```

| Status | Codes |
|---|---|
| 400 | `invalid_json`, `size_mismatch`, `invalid_idempotency_key` |
| 401 | `missing_key`, `invalid_key`, `revoked_key` |
| 403 | `missing_scope`, `invalid_upload_url` |
| 404, 405 | `not_found`, `method_not_allowed` |
| 409 | `slug_taken`, `slug_reserved`, `upload_url_used`, `idempotency_key_reused`, `in_progress` |
| 410 | `upload_url_expired` |
| 413 | `file_too_large`, `image_too_large`, `too_long` (whole request) |
| 415 | `file_type_not_allowed`, `file_content_mismatch` |
| 422 | `required`, `invalid_field`, `invalid_slug`, `unknown_field`, `too_long`, `bad_zip`, `content_type_mismatch`, `upload_not_found`, `upload_not_ready`, `wrong_upload_type` |
| 429 | `rate_limited`. Wait the seconds in the `Retry-After` header |
| 503 | `not_ready` |

## Examples

These need `jq`.

```bash
API=https://drawlead.com/api/v1
read -rs DRAWLEAD_KEY   # paste the key; it is not shown or saved in the history
AUTH="Authorization: Bearer $DRAWLEAD_KEY"

# Check the key
curl -s "$API/ping" -H "$AUTH"

# 1. Ask for an upload link
FILE=saree.html
UP=$(curl -s "$API/uploads" -H "$AUTH" -H "Content-Type: application/json" \
  -d "{\"filename\":\"$FILE\",\"content_type\":\"text/html\",\"size\":$(wc -c < "$FILE")}")

# 2. Send the file
curl -s -T "$FILE" "$(jq -r .upload_url <<< "$UP")"

# 3. Create the demo as a draft
ID=$(curl -s "$API/insights" -H "$AUTH" -H "Content-Type: application/json" \
  -H "Idempotency-Key: saree-demo-1" \
  -d "{\"type\":\"demo\",\"title\":\"Silk saree product page\",\"summary\":\"A sample product page for a saree shop.\",\"file_upload_id\":\"$(jq -r .upload_id <<< "$UP")\"}" | jq -r .id)

# 4. Publish it and get both links
curl -s -X POST "$API/insights/$ID/publish" -H "$AUTH" | jq '{url, demo_url}'

# Edit, unpublish, list, trash
curl -s -X PATCH "$API/insights/$ID" -H "$AUTH" -H "Content-Type: application/json" -d '{"title":"New title"}'
curl -s -X POST "$API/insights/$ID/unpublish" -H "$AUTH"
curl -s "$API/insights?status=published&type=demo" -H "$AUTH"
curl -s -X DELETE "$API/insights/$ID" -H "$AUTH"
```
