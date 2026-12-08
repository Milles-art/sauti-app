# Madini API

Laravel API that serves the Madini dataset to the React frontend in
`../sauti-react`. Alongside the social features (accounts via Sanctum bearer
tokens, posts, likes/follows, comments, trending), the API powers a personal
**library**: saved links are ingested in a queue and captured as real files
(video, article, PDF, image) with source credit and honest failure states,
organised into collections, searched with full-text search, and bounded by a
per-user storage quota. Video is streamed to the device (store-and-forward to
OPFS) rather than kept on the server; audio items currently get metadata only.

It also ships a **free subject catalog** (20 subjects, 33 materials, 14 shelves)
seeded from openly licensed sources — MIT OCW, LibreTexts, OpenStax, Project
Gutenberg, Open Library, OER Commons and Khan Academy. Books are online-reading
only: a short public-domain excerpt is searchable in the library, and the full
text opens at the free provider. No copyrighted file is stored. Run
`php artisan db:seed --class=CatalogSeeder` to (re)load it; seeding is idempotent.

## Run locally

```sh
composer install
php artisan migrate --seed     # SQLite at database/database.sqlite
php artisan serve              # http://127.0.0.1:8000
```

Re-seed at any time with `php artisan migrate:fresh --seed`. The seed data is
`database/seeders/data.json`, the exported reference dataset.

## Endpoints

All responses are JSON. Posts always include their `author`, and a repost's
`source` block includes its `author` too, so clients never need a second lookup.

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/api/posts` | Newest first. Optional `?category=` (exact), `?q=` (case-insensitive across body, title, handle, category, tags, author name) and `?tag=` (hashtag chip filter). |
| GET | `/api/posts/{id}` | 404 for unknown ids. |
| GET | `/api/authors` | Every creator. |
| GET | `/api/authors/{handle}` | One creator profile. |
| GET | `/api/authors/{handle}/posts` | That creator's posts, newest first. |
| GET | `/api/categories` | Explore categories. |
| GET | `/api/trending` | Trending tags in seeded order. |
| POST | `/api/register` | `{ name, email, password, password_confirmation }` → `201 { token, user }`. Unique email, 8-char minimum password. Throttled 5/min. |
| POST | `/api/login` | `{ email, password }` → `200 { token, user }`. Wrong credentials return a 422 with an `email` error. Throttled 10/min. |
| POST | `/api/auth/email-code` | `{ email }` → `{ sent, expiresInMinutes, devCode }`. Emails a 6-digit code (10 min TTL, 5 attempts). `devCode` is only returned with `MAIL_MAILER=log` outside production, for local demos. Throttled 5/min. |
| POST | `/api/auth/email-code/verify` | `{ email, code }` → `200 { token, user }`. Creates the account if the email is new. Throttled 10/min. |
| GET | `/api/auth/providers` | `{ providers: { google, apple, microsoft } }` — which OAuth buttons are configured. Public. |
| GET | `/api/auth/{provider}` | Redirects to the provider consent screen, or `503` with setup instructions when that provider has no credentials. |
| GET | `/api/auth/{provider}/callback` | Exchanges the code, links/creates the account, then redirects to `{FRONTEND_URL}/auth/callback?token=…`. |
| POST | `/api/logout` | Revokes the bearer token used for the request. Requires a token. |
| GET | `/api/user` | `{ user: { id, name, email } }` for the token's owner. Requires a token. |
| POST | `/api/posts/{id}/like` | Idempotent. → `{ liked: true, likes: N }` and increments the post's count. Requires a token. |
| DELETE | `/api/posts/{id}/like` | Removes your like. → `{ liked: false, likes: N }`. Requires a token. |
| POST | `/api/authors/{handle}/follow` | Idempotent. → `{ following: true, followers: N }` and increments the creator's count. Requires a token. |
| DELETE | `/api/authors/{handle}/follow` | Unfollows. → `{ following: false, followers: N }`. Requires a token. |
| GET | `/api/posts/{id}/comments` | A post's comments, oldest first, each with `author: { id, name }`. Public. |
| POST | `/api/posts/{id}/comments` | `{ body }` → `201 { comment, comments }` and increments the post's count. Requires a token, 30/min. |
| DELETE | `/api/comments/{id}` | Removes your own comment (403 otherwise). → `{ deleted: true, comments }`. Requires a token. |
| POST | `/api/posts` | `{ body, kind, category?, title?, tags?, media?, poster? }` → `201 Post`. `kind` is `text`/`image`/`audio`/`video`; non-text requires `media`. `category` must be a seeded category, `tags` ≤ 6 (normalized, `#`-stripped, deduped), `media`/`poster` must be `/storage/…` or an http(s) URL. Requires a token, 30/min. |
| POST | `/api/uploads` | multipart `file` + `kind` (`image`/`audio`/`video`) → `201 { url, kind, mime, bytes }`. The MIME type must match the kind; size caps are 8 MB image / 30 MB audio / 50 MB video. Requires a token, 20/min. |
| GET | `/api/saves` | The caller's saved items (the library). Optional `?kind=`, `?status=`, `?collection_id=`, `?page=`, `?per_page=`; returns `items`, `total`, `page`, `perPage`. Requires a token. |
| GET | `/api/saves/{id}` | One of the caller's saved items → `{ item }` (404 for anyone else's). Requires a token. |
| POST | `/api/saves/preview` | `{ url }` → `{ title, kind, creator, platform, thumbnail }`. Local URL parsing only, no outbound request. Requires a token, 60/min. |
| POST | `/api/saves/{id}/retry` | Requeues a `failed`/`quota`/`link_only` item → `{ item, duplicate: false }`. Requires a token, 60/min. |
| POST | `/api/saves` | `{ url, title, kind, source_type, collection?, collection_id?, tags?, quality?, license? }` → `201 { item, duplicate }`. `title`, `kind` and `source_type` are required; provenance comes from the server. Re-saving a `failed` item requeues it. Requires a token, 60/min. |
| DELETE | `/api/saves/{id}` | Deletes the caller's item (403 otherwise). Requires a token, 60/min. |
| PUT | `/api/saves/{id}` | Updates the caller's item (e.g. moves it to a collection). Requires a token, 60/min. |
| GET | `/api/saves/usage` | Storage quota: `{ used, limit, remaining }` in bytes (5 GB/user). Requires a token. |
| GET | `/api/saves/search` | `?q=` → ranked items with snippets from SQLite FTS5 across title, creator, collection, excerpt, article/PDF text, and transcript. Requires a token. |
| GET | `/api/collections` | The caller's collections. Requires a token. |
| POST | `/api/collections` | `{ name }` → `201` collection. Owner-only; duplicate names rejected. Requires a token, 30/min. |
| PUT | `/api/collections/{id}` | Renames the caller's collection. Requires a token, 30/min. |
| DELETE | `/api/collections/{id}` | Deletes the caller's collection; its items are kept. Requires a token, 30/min. |
| GET | `/api/saves/{id}/media` | Streams a captured video to its owner for store-and-forward to device storage. Requires a token. |
| POST | `/api/saves/{id}/media/received` | Owner confirms the received byte count; the server deletes its copy once the file is no longer needed. Requires a token, 60/min. |
| POST | `/api/saves/{id}/open` | Records that an item was reopened (the retrieval-rate KPI). Requires a token. |
| GET | `/api/saves/{id}/summary` | Opt-in local summary of the caller's own text. Requires a token and `summaries_enabled`. |
| GET | `/api/health` | Liveness and database probe; `503` when degraded. Public. |
| GET | `/api/tags` · POST `/api/tags` · DELETE `/api/tags/{id}` · PUT `/api/saves/{id}/tags` | Owner-scoped tags; `PUT` replaces an item's tags. Requires a token. |
| POST | `/api/exports` · GET `/api/exports/{id}` · GET `/api/exports/{id}/download` | Async ZIP export with `manifest.json` plus owned files; owner-only status and download. |
| POST | `/api/imports` | `{ items: [{ url, title, kind? }] }` → `{ imported, skipped }`. Credit is re-read from the source. Requires a token. |
| DELETE | `/api/user` | Deletes the account and prunes cloud objects no other member references. Requires a token. |
| GET | `/api/telemetry/capture` · GET `/api/telemetry/retrieval` | Aggregate capture health (per-platform success, `link_only` ratio) and retrieval rate. Requires a token. |
| GET | `/api/subjects` · GET `/api/subjects/{slug}` | Public genre → subject catalog and one subject's shelves + credited materials. No token needed. |
| GET | `/api/learn` · GET `/api/learn/discover` · GET `/api/learn/revisit` | My learning (progress + next lesson), public/community shelves, and items worth revisiting. Requires a token. |
| POST | `/api/learn/{id}/fork` | Copy a shared shelf into your own shelves with credited link-only items; no media is copied. |
| POST | `/api/learn` · GET/PUT/DELETE `/api/learn/{id}` · POST `/api/learn/{id}/publish` | Create, read, edit, delete and publish an ordered Shelf over the library. |
| POST/DELETE | `/api/learn/{id}/items` · PUT `/api/learn/{id}/items/{lesson}` | Add, reorder and remove lessons (owner only). |
| POST | `/api/learn/{id}/enroll` · POST `/api/learn/{id}/lessons/{lesson}/progress` · GET `/api/learn/{id}/next` | Enroll, mark lessons complete and resume at the next lesson. |
| GET/PUT | `/api/learn/{id}/lessons/{lesson}/notes` · GET `/api/learn/{id}/stats` | Private lesson notes and owner-only aggregate counts. |
| POST | `/api/publish` | Publishes a saved item, collection or **public shelf** with server-locked provenance; `share_policy: full` needs a permitted licence. Requires a token. |
| GET | `/api/publications` · GET `/api/publications/{id}` | The credited share feed (newest first) and one public credit record. `/p/{id}` serves Open Graph meta tags. |
| POST | `/api/publications/{id}/save` | Save a shared item into your own library; provenance comes from the locked publication. Requires a token. |
| POST | `/api/publications/{id}/reshare` · POST `/api/publications/{id}/report` · POST `/api/publications/{id}/hide` | Re-share chain, reporting and admin takedown. |
| GET | `/api/communities/mine` | Communities the caller is a member of. Requires a token. |
| GET | `/api/communities/{id}/members` | Up to 8 active member names for the community detail sidebar. Public. |
| GET | `/api/community-categories` · POST `/api/community-categories` · GET/POST `/api/communities` · GET `/api/communities/{id}` | Category → Community browsing and admin creation. Community shapes include `visibility` (`approval`/`invite_only`), `memberCount` and the caller's `membership` status. |
| POST | `/api/communities/{id}/join` · GET `/api/communities/{id}/requests` · POST `/api/communities/{id}/memberships/{id}/decide` · POST `.../remove` | Membership requests, approval and removal. Shelf reads/writes require `member` status. |
| GET/POST | `/api/communities/{id}/posts` · POST `/api/communities/{id}/posts/{post}/comments` · POST `.../hide` | Member-gated flat discussion; posts can carry a credited publication. |
| PUT | `/api/settings/summaries` | `{ enabled }` toggles local summaries for the caller. Requires a token. |

Authenticated requests send `Authorization: Bearer <token>`. Passwords are
hashed with `Hash::check` verification on login, and tokens are personal access
tokens stored in the `personal_access_tokens` table.

Read responses are enriched for whoever is asking: every post carries a
`liked` flag and every creator a `following` flag, both `false` for guests.
So a client needs no extra "which rows did I like" call.

Publishing mints a creator profile on the user's first post (handle derived
from the display name, suffixed on collision — `Kofi Beats` → `kofi.beats.2`)
and links it via `users.author_handle`. Uploads are stored on the `public`
disk under `storage/app/public/uploads/{kind}/` and served by the framework
at `/storage/…` (`serve` in `config/filesystems.php`), so media is reachable
with or without the `storage:link` symlink.

## Schema

- `authors` — handle (PK), name, bio, stats, verified, avatar, cover, location, followers
- `posts` — id (PK), handle (FK → authors), date, category (FK → categories), body, kind, title, tags (JSON), media, poster, likes, comments, reposts, source (JSON)
- `categories` — name (PK), image
- `trending_tags` — tag (PK), count
- `users` / `personal_access_tokens` — Laravel's auth tables (Sanctum); `users.author_handle` links a user to the creator profile they publish as
- `likes` — user_id + post_id, unique pair; the post's `likes` column is the live count
- `follows` — user_id + author_handle, unique pair; the creator's `followers` column is the live count
- `comments` — user_id, post_id, body; the post's `comments` column is the live count
- `storage/app/public/uploads/{image,audio,video}` — uploaded media files, served at `/storage/…`

The reference export ships comment **counts** but no comment bodies, so
`CommentSeeder` fills one row per count unit across six demo accounts
(`*@sauti.demo` / `sauti-demo-123`). That keeps the invariant "displayed count
== list length", which create/delete then preserve by moving both by one.

`kind` is one of `text`, `image`, `audio`, `video`. `source` holds a quoted
repost: `{ id, handle, body, media, author }`.

## Setup / deployment

`FRONTEND_URL` (default `http://127.0.0.1:5190`) is used for OAuth callbacks
and added to CORS `allowed_origins`. `APP_PUBLIC_URL` is the canonical base for
share links (`/post/{id}`, `/learn/{id}`, `/p/{id}`) — set it to the public
origin in production. `SANCTUM_STATEFUL_DOMAINS` is only needed if switching
from bearer tokens to cookie/SPA sessions.

OAuth providers become live once `GOOGLE_CLIENT_ID/SECRET`,
`MICROSOFT_CLIENT_ID/SECRET` or `APPLE_CLIENT_ID/SECRET` are set. The redirect
URI is `{APP_URL}/api/auth/{provider}/callback`.

Ingestion and exports need a queue worker (`php artisan queue:work`) and the
scheduler (`php artisan schedule:work`); `deploy/` holds the systemd units.
`YTDLP_BINARY`, `FFMPEG_BINARY`, `PDFTOTEXT_BINARY` and `OCR_BINARY` default to
the bare command names and can be overridden in `.env`.

The demo dataset is `DemoSeeder` (login `demo@madini.local` /
`madini-demo-123`, admin). It seeds collections, saved items, communities and
shelves; re-running it is idempotent.

To see the app under realistic load, run the opt-in volume seeder:

```sh
php artisan db:seed --class=VolumeSeeder
```

It creates 50 extra accounts (`viewer01@madini.demo` … `viewer50@madini.demo`,
password `madini-demo-123`), each with its own collections, 8–16 saved items
across all statuses, tags and shelves with progress; plus 14 feed authors, 44
posts, community memberships and discussion. Every account has different
content. It is idempotent and deliberately **not** part of `DatabaseSeeder`,
because the test suite asserts against the reference dataset counts.

## CORS

`config/cors.php` allows `FRONTEND_URL` plus origins matching `localhost` or
`127.0.0.1` on any port, which covers the Vite dev server. Add real deployment
domains to `allowed_origins` for production.
