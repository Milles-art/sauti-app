# Madini — Backend build plan

*Working plan for the Laravel API and its workers. Product rules live in `PRODUCT.md`; this file says what the server has to do, in what order, and how we know each step is done.*

Status date: 19 Nov 2026.

---

## 1. Where we are

| Area | State |
| --- | --- |
| Social core (auth, posts, likes, follows, comments, uploads, categories, authors, trending) | Built, tested |
| Saved items (`POST/GET/DELETE/PUT /api/saves`) | Built. Idempotent per user + URL, owner-only delete, validated provenance, server-side canonical URLs |
| Link reading (`IngestSavedItem` + yt-dlp metadata) | Built. Metadata first, then a capture job extracts content; `queued → fetching → ready / failed` with plain failure reasons |
| Capture: video (yt-dlp + ffmpeg), audio (Opus mono), subtitles, articles, PDFs (`pdftotext` + optional OCR), images | Built. Video normalised to H.264/AAC under a SHA-256 staging path; audio stored as Opus in the cloud; captions stored as transcripts with timestamped cues; article/PDF text extracted; thumbnails copied locally |
| Licence / provenance fields, quality options, capture-health telemetry | Built. `license`, `attribution`, `captured_at`, `provenance_verified`, `quality`, per-platform save rates, `link_only` ratio and retrieval rate |
| Store-and-forward video → OPFS | Built. Owner-only stream, device byte-count confirmation, server deletion once delivered, hourly `media:expire` sweep via a systemd timer |
| SSRF guard + egress proxy (`UrlGuard` / `EgressProxy`) | Built. Checks every hop and pins the address at connect time, including yt-dlp's internal redirects |
| Collections (`/api/collections`), search (`GET /api/saves/search`), quota (`GET /api/saves/usage`) | Built. Owner-only collection CRUD, SQLite FTS5 with snippets, 5 GB per-user quota charged once per stored object |
| Queue worker | systemd user service (`madini-queue.service`), restarts on failure. Needs linger to survive logout |
| Keep: collections, search, quota, tags, export/import, source re-check, account deletion | Built. Tags are a real model; export builds a `manifest.json` ZIP; import re-reads credit from source; `CheckSource` flags `source_missing` daily; account deletion prunes unreferenced cloud objects |
| Credit (Phase C) | Built. `POST /api/publish` copies provenance server-side, full media refused without a permitted licence, re-shares keep the original creator, OG link previews, takedown with audit log |
| Communities (Phase D) | Built. Category → Community, member-gated shelves (403 on every read), request/invite join, admin approval, flat comments, moderation with audit log |
| Depth (Phase E) | Built. OCR fallback for scanned PDFs (optional binary), timestamped transcript search, opt-in local summaries with no external model |
| Cloud store | Built behind `MEDIA_CLOUD_DISK`: local disk in dev, S3-compatible (R2) in production. Content-addressed by SHA-256 |
| Learning layer (Phase G) | Built. Ordered Shelves over the library, enrollment, progress, private lesson notes, gating, export manifest and credited feed sharing |
| Tests | 169 passing (791 assertions) |
| Deployment | Not deployed. Dev machine with SQLite; systemd worker + scheduler, `library:backup` snapshot command, `/api/health` probe |

**Still open:** speech-to-text for videos without captions (needs a provider decision); gallery-dl for galleries; automatic retries (manual re-save still works); paid plan decision; production host and R2 bucket provisioning; a real AI summary provider (current summaries are extractive and local by design).

---

## 2. Principles the backend must keep

1. **Credit is data.** Provenance (`source_url`, `platform`, `creator`) is set from the source, never from the client text. Feed posts get their canonical URL from the server, not from `window.location`.
2. **Honest states.** Every item is `queued`, `fetching`, `ready`, or `failed`, with a reason. Never report a file as stored when it is not.
3. **Store-and-forward video.** The server never keeps a video. It streams the file through to the device and deletes its copy.
4. **Cloud is for small things.** Metadata, thumbnails, transcripts, PDFs, audio, articles. Quota applies here.
5. **Export from day one.** Any user can leave with their links and files.

---

## 3. Phases

Each phase ends with something a user can see and a test that proves it.

### Phase A — Capture (in progress)

Goal: any supported link becomes a real item with its file, or an honest failure.

| # | Work | Done when |
| --- | --- | --- |
| A1 | Saves API, idempotency, provenance validation | ✅ Done |
| A2 | Link reading via yt-dlp metadata, queue job, status states | ✅ Done |
| A3 | Worker supervised by systemd | ✅ Done (needs linger for logout) |
| A4 | **Canonical post URLs** server-side; feed saves take URL, creator and text from the post record | ✅ Done. Forged client fields are ignored; URL uses `APP_PUBLIC_URL` |
| A5 | **Redirect and rebinding safety.** Every hop is checked, and all outbound fetches run through a loopback filtering proxy (`EgressProxy`) that re-resolves and pins each connection at connect time, covering redirects yt-dlp follows internally | ✅ Done. Verified live: YouTube video fetched through the proxy (563 KB); PDF fetched through the proxy. 124 tests |
| A6 | **Media download pipeline.** yt-dlp picks format ≤1080p under a 2 GB cap; ffmpeg normalises to H.264/AAC (`+faststart`); file stored under its SHA-256 in staging; identical files share one copy | ✅ Done. Verified live: 19-second YouTube video → 563 KB H.264/AAC MP4, hash matches record. Audio/podcast capture now stores Opus mono in the cloud through `CloudStore`; thumbnails are copied to a hashed cloud object and served at `/api/thumbnails/{sha}`. **Still open:** gallery-dl; staged-file cleanup on delivery is handled by `media:expire` |
| A7 | **Transcript.** Subtitles first (yt-dlp `--write-subs`), speech-to-text as fallback | ✅ Subtitles done, verified live: English captions from a YouTube video stored and returned by the API. Caption requests that fail (for example rate limiting) retry up to 3 times over 45 minutes. Preference: English, then regional English, then Swahili. Caption cues now carry their start second, so search results can point at the moment. **Still open:** speech-to-text for videos without captions (needs the transcription provider decision, open question 6) |
| A8 | **Store-and-forward video.** Owner-only download to the device; the device confirms the byte count; the server deletes its copy once every item sharing that file is delivered, or after 24 h (`media:expire`, hourly) | ✅ Done, verified live: staged file streamed into browser storage at the exact size, confirmed, server copy deleted, card reads "On this device". 91 tests. **Deviations:** streams over the owner's login instead of a signed URL (signed URLs depend on the host name and would break behind the preview proxy); the device checks size, not SHA-256 (hashing a 2 GB file in the browser is not practical yet). the hourly sweep runs via the `madini-scheduler.timer` systemd unit (installed). Playback from OPFS is now built: the item dialog opens a blob URL for the stored file |
| A9 | **Cloud store** (S3-compatible: local disk in dev, R2 in production), content-addressed by SHA-256 | ✅ Done. `CloudStore` selects the disk from `MEDIA_CLOUD_DISK`; local disk in dev, S3-compatible (R2) in production. Content-addressed by SHA-256, quota checked before storing |
| A10 | **Article and PDF handlers.** Readability for articles; direct fetch + text extraction (`pdftotext`) for PDFs | ✅ Done, verified live: Wikipedia article → 23,699 chars of readable text with credit and lead image; W3C PDF → 13 KB cloud copy with extracted text. 104 tests. **Open:** gallery-dl not installed; OCR for scanned PDFs is Phase E1 |
| A11 | **Image handler** (direct fetch; gallery-dl later) | ✅ Done, verified live: Wikimedia image → 9 KB cloud copy with credit. **Open:** gallery-dl for galleries |
| A12 | **Failure reasons** written as user-facing sentences, never raw tool output | ✅ Done. Connection errors, redirects, unsupported types, thin pages, size caps, private pages, failed downloads/conversions all have plain reasons with tests. Re-saving a `failed` link requeues it (retry). **Open:** retry is manual (resave), not automatic |

**Exit criteria:** a link to a YouTube video, a podcast MP3, a blog article, a PDF, and an image each finish as `ready` (or an honest `failed`), and the video reaches a device.

### Phase B — Keep

Goal: the library is organised, searchable, quota-limited, and exportable.

| # | Work | Done when |
| --- | --- | --- |
| B1 | **Collections** table and API (create, rename, delete, move items). Items belong to at most one collection in v1 | ✅ Done. Migration backfills existing collection strings. CRUD is owner-only, name clashes rejected, deleting a collection keeps its items. `PUT /api/saves/{id}` moves an item. UI: Collections panel + item-dialog picker. 120 tests. **Open:** explicit collection ordering (currently alphabetical) |
| B2 | **Tags** table (replacing the current free-text tags) | ✅ Done. `tags` + `saved_item_tag` tables, owner-scoped names, `PUT /api/saves/{id}/tags`, included in the item shape and exports; unused names pruned |
| B3 | **Full-text search** over title, creator, collection name, excerpt, article text, PDF text, transcript | ✅ Done. SQLite FTS5 with sync triggers and safe tokenisation (FTS operators neutralised); LIKE fallback for other databases. `GET /api/saves/search?q=` returns ranked items with snippets. UI uses server search when signed in, local filter otherwise. 135 tests. **Open:** MySQL FULLTEXT/Postgres tsvector indexes are not yet created (the fallback works but is unindexed) |
| B4 | **Dedupe by content hash as well as URL.** Same file saved from two URLs is one stored copy | ✅ Done at the object layer: `MediaObject` is keyed by SHA-256 and `CloudStore::put` reuses an existing object. Item-level dedupe remains URL-based, which is the desired behaviour (two items, one file) |
| B5 | **Quota.** 5 GB per user, computed from referenced cloud objects (not uploads). Enforced before a cloud copy is made. Returns a clear message with options (upgrade, delete, export) | ✅ Done. `QuotaService` charges each stored object once per user, even when several items share it. `GET /api/saves/usage` reports used/limit/remaining. At the cap the item keeps credit + text with status `quota` and a plain reason ("storage is full... remove an item or export"); no file is stored and nothing is silently deleted. 111 tests. **Open:** automatic enforcement for future audio (the hook is in WebCapture::store, ready to reuse) |
| B6 | **Quality options** on save: audio-only for talks, lower video quality. Stored per item | ✅ Done. `quality` validated on save; `audio_only` stores Opus in the cloud and keeps captions searchable. UI select on the Downloader |
| B7 | **Source re-check.** Scheduled job checks each `ready` item's source every ~30 days. If gone, item is flagged `source_missing`; our copy stays | ✅ Done. `CheckSource` runs daily through the scheduler, batches 200 items, flags `source_missing_at` on 404/410 and leaves our copy and credit intact |
| B8 | **Export.** Zip with `manifest.json` (links, titles, credits, collections, tags, timestamps) plus files the user owns. Async job, download link emailed or shown | ✅ Done. `GenerateExport` builds `madini-library/1` ZIP with manifest + owned cloud files; `POST /api/exports`, status + owner-only download. `POST /api/imports` re-imports links and re-reads credit from source |
| B9 | **Account deletion** removes references, then unreferenced objects | ✅ Done. `DELETE /api/user` removes the account and prunes cloud objects that no other member references (tested) |

**Exit criteria:** a user can organise 500 items into collections, find one by a sentence in its transcript, hit the quota cleanly, and export everything.

### Phase C — Credit

Goal: public sharing carries provenance that cannot be removed.

| # | Work | Done when |
| --- | --- | --- |
| C1 | **Publish** a saved item or collection. Server copies `source_url`, `platform`, `creator` into the public record; the client cannot override them | ✅ Done. `POST /api/publish` reads provenance from `SavedItem`; forged client fields are ignored (tested) |
| C2 | **Share policy.** Default publish = credit + title + thumbnail + note/excerpt. Full media public only when the user marks it as their own work or the licence permits (stored flag, checked server-side) | ✅ Done. `share_policy` defaults to `credit`; `full` is refused unless the stored licence permits it (tested) |
| C3 | **Share cards.** Public read endpoint returns credit metadata for link previews (Open Graph) | ✅ Done. `GET /api/publications/{id}` returns JSON credit; `/p/{id}` serves OG/Twitter meta tags with title and creator |
| C4 | **Re-share provenance.** A re-share keeps the original creator and links to the first publication | ✅ Done. Re-shares point at the first publication and copy its creator/source (tested) |
| C5 | **Takedown.** Report + remove flow with an audit log; credit cannot be stripped from a takedown copy | ✅ Done. Report and admin hide endpoints write `audit_logs`; hidden publications return 404 with credit rows unchanged |

**Exit criteria:** a published item keeps its credit through re-share, link preview, and export.

### Phase D — Communities

Goal: curated shared shelves, gated by membership.

| # | Work | Done when |
| --- | --- | --- |
| D1 | Models: categories, communities, memberships (`invited`, `requested`, `member`, `removed`), community shelves | ✅ Done. Six migrations and matching models; membership has `invited/requested/member/removed` |
| D2 | Join flow: invite link or request; admins approve or decline | ✅ Done. `POST /communities/{id}/join`, admin requests + decide; non-members get 403 on shelf reads and writes (tested) |
| D3 | Admin role: create categories and communities, manage requests | ✅ Done. `users.is_admin` flag; admin-only category/community create, requests, moderation |
| D4 | Community posts and flat comments, all with provenance | ✅ Done. Community posts can point at a publication; read response includes locked `credit` and flat comments |
| D5 | Moderation basics: remove a member, hide a post, audit log | ✅ Done. Membership status becomes `removed` immediately; hidden posts are excluded; every action audited |

**Exit criteria:** an invite-only community works end to end, and access is enforced on every read path.

### Phase E — Depth

Goal: search and summaries reach inside media.

| # | Work | Done when |
| --- | --- | --- |
| E1 | OCR for scanned PDFs (only when `pdftotext` returns almost nothing) | ✅ Done when `OCR_BINARY` is installed; `PdfText` falls back to OCR only on thin pdftotext output and degrades honestly without the binary |
| E2 | Full transcript search with timestamps; result links to the moment | ✅ Done. Cues store start seconds, search results include `matches[{seconds,text}]`, the UI shows the second, and opening a device-backed result plays from that moment |
| E3 | AI summaries over the user's own library only. Source text is never sent to train a shared model; the user can turn it off | ✅ Done as opt-in local extractive summaries (`summaries_enabled`, `GET /saves/{id}/summary`). No external call or shared model. A real generative provider remains a product decision |

### Phase F — Reach

Goal: installable app and Android-ready storage.

| # | Work | Done when |
| --- | --- | --- |
| F1 | Production hosting: MySQL or Postgres, R2 bucket, HTTPS, env-based secrets | 🟡 Config ready (`MEDIA_CLOUD_DISK`, S3 disk, `APP_PUBLIC_URL`, CI workflow); host and bucket still need provisioning |
| F2 | Supervised services: web app, queue worker, scheduler (all restart on failure, logs kept) | 🟡 Worker + scheduler have systemd units; web app supervisor and host restart policy still pending |
| F3 | Backups: database daily, object store versioning | 🟡 `php artisan library:backup` writes a dated snapshot; scheduling, R2 versioning and a restore drill still pending |
| F4 | Android: device file access API contract, same endpoints | 🟡 API contract is stable and reused by the PWA; the Android packaging itself is not built |

---

## 4. Cross-cutting work (every phase)

**Security**
- Rate limits on every write and on the ingestion trigger (already on saves, posts, comments; add on publish and export).
- Input validation on every URL; no server-side fetch without the guard.
- yt-dlp and ffmpeg run with argument arrays, no shell. Pin versions; update monthly.
- Sanctum tokens: expiry and rotation (currently no expiry).
- Secrets only in environment, never in the repo. The ngrok token is on the dev machine only.

**Observability**
- Structured logs for each ingestion step (source, duration, outcome, reason code).
- Per-platform success rate and `link_only`/`failed` ratio (from `PRODUCT.md`).
- Retrieval rate: items reopened after 7+ days.
- Alert when the queue backlog or failure rate spikes.

**Testing**
- Keep tests fast with fakes for yt-dlp, ffmpeg, and object storage.
- One opt-in live test per platform, run weekly, never in CI.
- Every API endpoint has an auth test (guest, owner, other user).

**Data**
- Migrations only forward in production; every migration reviewed for lock time.
- Soft-delete for user-visible content; hard-delete on account deletion.

---

## 5. Decisions needed from you

1. **Paid plan:** free-only with a hard limit, or a paid tier in v1? (`PRODUCT.md` open question 7.)
2. **Video quality default:** 720p or 1080p, and is audio-only the default for lectures?
3. **Platforms in v1:** YouTube only, or also TikTok, Instagram, podcasts (RSS), X? Each adds maintenance because sites change.
4. **Hosting:** Cloudflare R2 for files is decided. Which host runs the API (Laravel Cloud, Fly, a VPS)?
5. **Admin:** who can create communities in v1 — you only, or invited moderators?
6. **Transcription:** free subtitles only at first, or pay for speech-to-text (cost per hour of audio to be confirmed)?

---

## 6b. Phase G — Learning layer (built 20 Nov 2026)

Research and design: `LEARNING_DESIGN.md`. Product rule: `PRODUCT.md` pillar 4.

| # | Work | State |
| --- | --- | --- |
| G1 | `learning_paths`, `learning_path_items`, `enrollments`, `lesson_progress`, `lesson_notes` tables and models | ✅ Done |
| G2 | Shelf CRUD, ordered lessons (add / reorder / remove), owner-only edits | ✅ Done |
| G3 | Access rules: private (owner), community (members), public (signed-in); 403 tested on every read | ✅ Done |
| G4 | Enrollment, lesson progress, "next lesson", aggregate completion per shelf | ✅ Done |
| G5 | Private per-lesson notes | ✅ Done |
| G6 | Export manifest includes shelves with ordered lesson URLs + instructions | ✅ Done |
| G7 | Share a public shelf to the feed with curator and canonical URL copied server-side | ✅ Done |
| G8 | Save a credited share into your own library (`POST /publications/{id}/save`); provenance from the locked publication | ✅ Done |
| G9 | Fork a shared shelf into your own shelves with credited link-only items, no media copied | ✅ Done |
| G10 | Retrieval mechanics: `GET /learn/revisit` surfaces items saved 7+ days ago and not opened in 14 days; `POST /saves/{id}/open` clears them | ✅ Done |
| G11 | Automatic retries for unexpected ingestion exceptions (up to 3, spaced 15/30 min); honest `link_only` results stay put | ✅ Done |
| G12 | Free subject catalog: `subjects` (genre → subject), `catalog_items` side table, `CatalogSeeder` with real sources (MIT OCW, LibreTexts, OpenStax, Project Gutenberg, Open Library, OER Commons, Khan Academy), public `/api/subjects` | ✅ Done — 20 subjects, 33 materials, 14 shelves, 14 credited publications |
| G13 | Books are online-only: `reading_mode`/`reader_url`, short public-domain excerpt kept for search, no copyrighted file stored | ✅ Done |
| G14 | Social → Learn loop: seeded publications link to `/learn/{id}`; Home subject strip + credited share strip | ✅ Done |

Frontend: "Learn" is the first destination, with continue-learning cards, discover, shelf detail, ordered lessons, progress, notes and share-to-feed. The Home feed remains one tap away.

---

## 6. Order of work from here

A1–A12, B1–B9 and C1–C5 and D1–D5 and E1–E3 are now implemented (F1–F4 are configuration/ops work). The remaining work is:

1. **Decide and provision production** — choose the API host, create the R2 bucket, set `MEDIA_CLOUD_DISK=s3` plus AWS credentials, HTTPS and secrets. Add the web app to service supervision and schedule `library:backup` daily.
2. **Close the capture gaps** — speech-to-text for videos without captions (needs the transcription decision), gallery-dl for galleries, and automatic retries instead of manual re-save.
3. **Close the storage gaps** — R2 versioning and a monthly restore drill; consider SHA-256 verification of device-delivered files.
4. **Decide the paid plan** and whether a real generative summary provider is wanted (the current summaries are local and extractive by design).

Frontend work runs alongside: the library reads the new fields as each backend step lands, and each step must leave the UI truthful (no "ready" until the file is stored).

---

## 7. Risks

| Risk | Effect | Mitigation |
| --- | --- | --- |
| Platforms change or block yt-dlp | Saves start failing across a platform | Weekly live test; pin and update yt-dlp; honest `failed` state |
| Copyright claims on stored media | Takedowns, legal exposure | Store only for the owner's own use; publish credit, not files, by default; takedown flow (C5) |
| Storage cost grows faster than planned | Margin loss | Video stays on device; quota; content-addressed dedupe; quality defaults |
| Egress cost on reopened libraries | Bills grow with use, not storage | R2 (zero egress); avoid Stream (duration pricing) |
| Device-bound video lost on browser reset | User loses files | Persistent storage request, export, clear "On this device" labels |
| Queue stalls when the host sleeps | Saves stay `queued` | Supervised worker (done locally); production host with restart policy |
| SSRF via redirects | Server reads internal services | A5: check every hop and pin the address |

---

*Update this file when a phase closes or a decision changes. Product rules change in `PRODUCT.md` first.*
