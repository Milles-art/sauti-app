# Backend gaps for the current frontend

Generated after wiring `sauti-react` to the live Laravel API at `http://127.0.0.1:8000/api`.

Backend: `sauti-api/` · 92 routes · 35 migrations (all applied) · Sanctum bearer tokens.
Frontend: `sauti-react/` · static Madini pages under `src/pages/*.html`, bound by `src/connect.ts` via `src/api.ts`.

## Progress

- **Phase 1 — DONE.** All 14 frontend items built. Added `GET /api/saves/{id}`,
  `POST /api/saves/preview`, `POST /api/saves/{id}/retry`, `GET /api/communities/mine`,
  `?kind/status/collection_id/page/per_page` on `/api/saves`, `?tag=` on `/api/posts`,
  and `visibility`/`memberCount`/`membership` on communities. Added `DemoSeeder`
  (admin user, 3 collections, 7 saved items, 5 categories, 6 communities, 3 shelves).
  Frontend now renders all pages as `live`. 169/169 backend tests pass.
- **Phase 2 — DONE.** Queue workers + scheduler already running; `yt-dlp`, `ffmpeg`,
  `pdftotext`, `tesseract` installed and pinned in `.env`. Fixed
  `CloudStore::readToLocal()` (a missing cloud file returned `null` and crashed
  exports with a `TypeError`). Verified a real Wikipedia article goes
  `queued → fetching → ready`, a YouTube video resolves to `ready / YouTube`,
  and an export goes `queued → ready` and downloads a valid ZIP.
- **Phase 3 — DONE.** `email_codes` + `oauth_accounts` tables, `EmailCodeController`
  (send/verify, hashed codes, 10-min TTL, 5 attempts), `EmailCodeMail`, and a
  config-driven `OAuthController` for Google/Apple/Microsoft. Added
  `GET /api/auth/providers` so the UI never offers a dead provider button.
  Frontend auth page now has three tabs (Sign in / Create account / Email code),
  the three provider buttons follow real backend redirects, and
  `/auth/callback` stores the OAuth token. Email-code sign-in verified
  end-to-end from the browser. OAuth redirects are live but need real client
  credentials in `.env` before a provider can be exercised.
- **Phase 4 — DONE.** `FRONTEND_URL`, `APP_PUBLIC_URL`, `SANCTUM_STATEFUL_DOMAINS`
  and OAuth env vars added to `.env` / `.env.example`; the dead Cloudflare
  tunnel URL replaced. `config/cors.php` now allows `FRONTEND_URL` (verified:
  allowed for that origin, absent for foreign origins). `README.md` updated with
  correct payloads, throttles, all new endpoints and deployment notes.

Demo login: `demo@madini.local` / `madini-demo-123` (admin).

All four phases complete. Backend: 97 routes, 36 migrations, 169/169 tests pass.
Frontend: 10 routes, `npm ci` + `tsc` + `vite build` pass.

---

## 1. What is now connected

| Page | Live endpoints bound | Behaviour when signed out / API empty |
|---|---|---|
| `/` (landing) | `GET /api/health` | static (marketing page, no data) |
| `/library` | `GET /saves`, `GET /collections`, `GET /saves/usage`, `GET /saves/search?q=`, `POST /exports`, `POST /collections`, `POST /saves/{id}/open` | keeps the 7 sample cards; shows a toast on 401 |
| `/capture` | `GET /collections`, `POST /saves` | form still works; "File in" cycles through real collections |
| `/feed` | `GET /posts`, `GET /authors`, `GET /categories`, `GET /trending`, `GET /publications`, `POST/DELETE /posts/{id}/like`, `POST /posts`, `POST /publications/{id}/save`, `POST/DELETE /authors/{handle}/follow` | public endpoints render live seeded posts |
| `/shelves` | `GET /learn`, `POST /learn` | falls back to `discover` paths, then sample cards |
| `/communities` | `GET /communities`, `GET /community-categories`, `POST /communities/{id}/join` | keeps the 6 sample cards (backend returns `[]`) |
| `/auth/sign-in` | `POST /login`, `POST /register` | email/password form revealed by "Continue with email code" |

Verified end-to-end: register/login stores `sauti-token`, a capture form submit created a real `saved_items` row, the feed rendered 12 live posts, shelves rendered 14 live discover paths, like/follow/join/export handlers are wired, `tsc` + `vite build` + `npm ci` all pass.

---

## 2. Missing backend FILES (need to be created)

### A. OAuth / email-code sign-in — the auth page's 4 buttons have no backend

`sauti-api/app/Http/Controllers/Api/OAuthController.php` **(NEW)**
- `redirect($provider)` and `callback($provider)` for `google`, `apple`, `microsoft`.
- Needs `laravel/socialite` (or manual OIDC) in `composer.json`, provider credentials in `config/services.php`, and a migration for `oauth_accounts` (`user_id`, `provider`, `provider_user_id`, `token`, `refresh_token`, timestamps; unique `provider+provider_user_id`).
- Add to `routes/api.php`: `GET api/auth/{provider}`, `GET api/auth/{provider}/callback`.

`sauti-api/app/Http/Controllers/Api/EmailCodeController.php` **(NEW)**
- `POST api/auth/email-code` → generate + mail a short code, `POST api/auth/email-code/verify` → return `{token, user}` like `/login`.
- Needs a migration `email_codes` (`email`, `code_hash`, `expires_at`, `attempts`) and a mailable/notification. `config/mail.php` currently has Postmark/Resend keys declared but unused.

`sauti-api/config/services.php` — add `google`, `apple`, `microsoft` blocks (client id/secret/redirect).
`sauti-api/routes/api.php` — register the 4–6 new auth routes.
`sauti-api/.env.example` — add `GOOGLE_CLIENT_ID/SECRET`, `APPLE_*`, `MICROSOFT_*`, `MAIL_*`.
`sauti-api/database/migrations/xxxx_create_oauth_accounts_table.php` and `..._create_email_codes_table.php` **(NEW)**.

> Until these exist, `src/connect.ts` explicitly tells the user "OAuth providers are not implemented on the backend yet" and the email-code button falls back to the email/password form.

### B. Saved-item detail page — frontend links to `/library/{id}`, backend has no `show`

`sauti-api/app/Http/Controllers/Api/SavedItemController.php` — add `show(SavedItem $savedItem)` returning `{ "item": $this->shape($savedItem) }` (plus `transcript`, `bodyText`, `summary`, `note`, `matches`).
`routes/api.php` — add `GET api/saves/{savedItem}` **before** the `{savedItem}` mutation routes (watch the `/saves/usage`, `/saves/search` ordering).
`sauti-react/src/pages/library-item.html` **(NEW, frontend)** — a detail page for the `/library/{id}` route; currently it 404s.

### C. Capture needs a URL pre-resolve endpoint

`app/Http/Controllers/Api/SavedItemController.php` — add `preview(Request $r)` / `POST api/saves/preview` that resolves `url` → `{title, kind, creator, platform, thumbnail, license}` **before** saving.
The frontend only collects a URL but the backend `POST /api/saves` **requires** `title`, `kind`, `source_type`. Right now `src/connect.ts` sends the URL as the title and hardcodes `kind: 'link'`, so saved items are mis-typed. A preview endpoint lets the UI stay truthful.

Also add `GET api/saves` support for `?kind=`, `?status=`, `?collection_id=` so the Library filter chips are real server filters instead of client-side only.

### D. Communities — the API returns `[]` and lacks the fields the page renders

`sauti-api/database/seeders/CommunityCategorySeeder.php` **(NEW)** — seed `Science`, `Technology`, `Languages`, `Arts`, `Business`.
`sauti-api/database/seeders/CommunitySeeder.php` **(NEW)** — seed the 6 communities shown on the page (Physics Learners, Astro Nights, Web Craft, Kiswahili Circle, Sketchbook Club, Founders Reading Room) with their descriptions.
`sauti-api/database/seeders/DatabaseSeeder.php` — call both seeders.
`app/Models/Community.php` — add `memberCount` (count of `status='member'` memberships) and `visibility` (`approval | invite_only`).
`app/Http/Controllers/Api/CommunityController.php`:
- `index()` → include `memberCount`, `category`, `visibility`, and the caller's `membership` status so the frontend can render `Admin / Member / Requested / Request to join / Invite only`.
- add `mine()` → `GET api/communities/mine` for the "Your communities" row (Physics Learners, Web Craft).
- add `memberCount` to the `show()` shape.
`routes/api.php` — add `GET api/communities/mine` **before** `api/communities/{community}`.

`app/Models/User.php` / a seeder — no admin user is seeded. `POST api/community-categories`, `POST api/communities`, `.../requests`, `.../decide`, `.../remove` are admin-only (`is_admin`), so **every** registered user gets 403 and the community flow cannot be exercised. Add an admin seeder or a `php artisan` command to promote a user.

### E. Feed credited-material cards

`app/Http/Controllers/Api/PostController.php` — the frontend design shows a "credit card" (`title`, `description`, `blockquote`, `Credit X on Y`, `Original` link) on shared posts. `GET /api/posts` returns bare social posts with only a `source` repost object. Add a `credit` object to the post shape (join `publications`/`saved_items`) or add `GET api/feed` that merges `posts` + `publications`.
`app/Http/Controllers/Api/PublishController.php` — add a `shareUrl`/`sourceUrl` suitable for the frontend's "Original" link today it emits `/learn/{id}` built from `APP_PUBLIC_URL`.
`routes/web.php` — `/p/{publication}` expects a publication id, but the frontend "Copy link" builds `/p/{postId}`. Add a post preview route or change the client.
`app/Http/Controllers/Api/PostController.php` — add `?tag=` filtering so the `#biology`, `#languages` … chips work server-side.

### F. Shelves / learning seed + progress fields

`sauti-api/database/seeders/LearningPathSeeder.php` **(NEW)** — a fresh account has zero enrollments; `/api/learn` returns `learning: []` and the page falls back to `discover`. Seed 3 demo shelves (published/private, with lesson counts and progress) so the page matches its design.
`app/Http/Controllers/Api/LearningPathController.php` — `POST /api/learn` requires a `title`; the "New shelf" button currently uses `window.prompt`. A `GET api/learn/{path}/next` exists but no UI uses it.

### G. Library seed data

`sauti-api/database/seeders/SavedItemSeeder.php` **(NEW)** — a new account has an empty library, so `/library` falls back to the sample HTML. Seed the 7 demo items (with `ready / link_only / failed` states, `mediaState`, `durationSeconds`, `sizeBytes`, `collection_id`) attached to a demo user, and seed the 4 collections.
`app/Http/Controllers/Api/SavedItemController.php` — add `POST api/saves/{savedItem}/retry` (today retry = re-POST the same URL, which only requeues `failed` items) and a `GET api/saves/usage` "this device" counter is client-side only (OPFS), so no backend change strictly needed.

### H. Export / import

`POST api/exports` dispatches `GenerateExport` — **without `php artisan queue:work` the download never becomes `ready`**. `deploy/madini-queue.service` exists but must be installed/started; `deploy/madini-scheduler.timer` likewise for `media:expire` / `CheckSource`.
`app/Http/Controllers/Api/ImportController.php` — validates `items.*.collection` but never creates/links the collection (dead field). Fix the loop.
`config/services.php` — `YTDLP_BINARY`, `FFMPEG_BINARY`, `PDFTOTEXT_BINARY` must be installed or every capture stays `queued`/`failed`. Add real speech-to-text and summary providers (currently local extractive only).

---

## 3. Config / deployment gaps (files to edit)

| File | Change |
|---|---|
| `sauti-api/config/cors.php` | `allowed_origins = []` + pattern `localhost\|127.0.0.1` only. A frontend on any real domain/tunnel is blocked. Add `FRONTEND_URL` to allowed origins (or keep using the Vite `/api` proxy). |
| `sauti-api/.env.example` | No `FRONTEND_URL`, no `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN=null` literal. Add them. |
| `sauti-api/.env` | `APP_PUBLIC_URL` points at a dead `trycloudflare.com` tunnel → canonical `/post/{id}`, `/learn/{id}`, `/p/{id}` share URLs are wrong. Set it to the real public URL. |
| `sauti-react/vite.config.ts` | Proxy is `/api → 127.0.0.1:8000` (reconciled). For a production build set `VITE_API_URL` to the absolute API root; no `.env.production` exists yet. |
| `sauti-api/README.md` | Stale: says `POST /api/saves` takes `{url, title?, kind?, collection?}` but the controller **requires** `url, title, kind, source_type`; says throttle 6/min but routes are 5/10/60. Update to match controllers/tests. |
| `sauti-api/routes/api.php` | All 88 routes are **unnamed** — frontend hardcodes `/api/...`. Optional: add `->name()` and generate a route manifest. |

---

## 4. Frontend-side gaps (for completeness, not backend work)

- `src/pages/library-item.html` missing — `/library/{id}` links 404.
- `/people/{handle}` (feed author links) has no page.
- The "Built with Hercules" badge and dark-mode toggle are static HTML; the toggle is handled by a delegated listener in `src/main.tsx`, but there is no `Sign out` / account menu wired to `POST /api/logout`.
- OPFS "612 MB on this device" is hardcoded; the backend quota endpoint only reports cloud bytes.
- Search is debounced to `/saves/search`, but the type/status chips are client-side only.

---

## 5. Priority order

1. **Seed data** (library items, collections, communities + categories, shelves, an admin user) — otherwise every authenticated page looks empty and the demo fallback hides the integration.
2. **Queue worker + media binaries** — otherwise `POST /api/saves` and exports never complete.
3. **CORS / `VITE_API_URL` / `APP_PUBLIC_URL`** — needed as soon as the frontend is not served from localhost.
4. **OAuth + email-code endpoints** — needed for the sign-in page to match its design.
5. **`GET /api/saves/{id}` + preview endpoint + `/library/{id}` page** — needed for the library cards to be useful.
6. **Community `memberCount`/`visibility`/`membership` + `mine`** — needed for the communities page states.
7. **Feed `credit` object / merged feed** — needed for credited-material cards.
