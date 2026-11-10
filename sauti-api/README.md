# Sauti API

Laravel API that serves the Sauti dataset to the React frontend in
`../sauti-react`. The read endpoints, accounts (Sanctum bearer tokens),
likes/follows, comments, and publishing with local media storage are live;
notifications are the planned next phase.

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
| GET | `/api/posts` | Newest first. Optional `?category=` (exact) and `?q=` (case-insensitive search across body, title, handle, category, tags, and author name). |
| GET | `/api/posts/{id}` | 404 for unknown ids. |
| GET | `/api/authors` | Every creator. |
| GET | `/api/authors/{handle}` | One creator profile. |
| GET | `/api/authors/{handle}/posts` | That creator's posts, newest first. |
| GET | `/api/categories` | Explore categories. |
| GET | `/api/trending` | Trending tags in seeded order. |
| POST | `/api/register` | `{ name, email, password, password_confirmation }` → `201 { token, user }`. Unique email, 8-char minimum password. Throttled 6/min. |
| POST | `/api/login` | `{ email, password }` → `200 { token, user }`. Wrong credentials return a 422 with an `email` error. Throttled 6/min. |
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

## CORS

`config/cors.php` allows origins matching `localhost` or `127.0.0.1` on any
port, which covers the Vite dev server. Widen `allowed_origins` for a real
deployment domain.
