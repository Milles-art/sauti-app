# Madini — Backend build plan

*Working plan for the Laravel API and its workers. Product rules live in `PRODUCT.md`; this file says what the server has to do, in what order, and how we know each step is done.*

Status date: 15 Nov 2026.

---

## 1. Where we are

| Area | State |
| --- | --- |
| Social core (auth, posts, likes, follows, comments, uploads, categories, authors, trending) | Built, tested |
| Saved items (`POST/GET/DELETE /api/saves`) | Built. Idempotent per user + URL, owner-only delete, validated provenance |
| Link reading (`IngestSavedItem` + yt-dlp metadata) | Built. Metadata only, no downloads. `queued → ready / failed` |
| SSRF guard (`UrlGuard`) | Built. Checks the address once, before the fetch |
| Queue worker | systemd user service, restarts on failure. Needs linger to survive logout |
| Tests | 48 passing (feature tests, fake process for yt-dlp) |
| Deployment | None. Runs on the dev machine with SQLite |

**Not built:** media storage, article/PDF/image handlers, transcripts, collections, search, quota, export, communities, publishing with credit, source re-checks, production hosting.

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
| A6 | **Media download pipeline.** yt-dlp picks format ≤1080p under a 2 GB cap; ffmpeg normalises to H.264/AAC (`+faststart`); file stored under its SHA-256 in staging; identical files share one copy | ✅ Done for **video**, verified live: 19-second YouTube video → 563 KB H.264/AAC MP4, hash matches record. **Still open:** thumbnails stay as source links (not copied); Opus audio for speech comes with the audio handler; staged files are not yet cleaned up (A8) |
| A7 | **Transcript.** Subtitles first (yt-dlp `--write-subs`), speech-to-text as fallback | ✅ Subtitles done, verified live: English captions from a YouTube video stored and returned by the API. Caption requests that fail (for example rate limiting) retry up to 3 times over 45 minutes. Preference: English, then regional English, then Swahili. **Still open:** speech-to-text for videos without captions (needs the transcription provider decision, open question 6) |
| A8 | **Store-and-forward video.** Owner-only download to the device; the device confirms the byte count; the server deletes its copy once every item sharing that file is delivered, or after 24 h (`media:expire`, hourly) | ✅ Done, verified live: staged file streamed into browser storage at the exact size, confirmed, server copy deleted, card reads "On this device". 91 tests. **Deviations:** streams over the owner's login instead of a signed URL (signed URLs depend on the host name and would break behind the preview proxy); the device checks size, not SHA-256 (hashing a 2 GB file in the browser is not practical yet). the hourly sweep runs via the `madini-scheduler.timer` systemd unit (installed); playback from the device is not built |
| A9 | **Cloud store** (S3-compatible: local disk in dev, R2 in production), content-addressed by SHA-256 | Two saves of the same file store one object and two references |
| A10 | **Article and PDF handlers.** Readability for articles; direct fetch + text extraction (`pdftotext`) for PDFs | ✅ Done, verified live: Wikipedia article → 23,699 chars of readable text with credit and lead image; W3C PDF → 13 KB cloud copy with extracted text. 104 tests. **Open:** gallery-dl not installed; OCR for scanned PDFs is Phase E1 |
| A11 | **Image handler** (direct fetch; gallery-dl later) | ✅ Done, verified live: Wikimedia image → 9 KB cloud copy with credit. **Open:** gallery-dl for galleries |
| A12 | **Failure reasons** written as user-facing sentences, never raw tool output | ✅ Done. Connection errors, redirects, unsupported types, thin pages, size caps, private pages, failed downloads/conversions all have plain reasons with tests. Re-saving a `failed` link requeues it (retry). **Open:** retry is manual (resave), not automatic |

**Exit criteria:** a link to a YouTube video, a podcast MP3, a blog article, a PDF, and an image each finish as `ready` (or an honest `failed`), and the video reaches a device.

### Phase B — Keep

Goal: the library is organised, searchable, quota-limited, and exportable.

| # | Work | Done when |
| --- | --- | --- |
| B1 | **Collections** table and API (create, rename, delete, move items). Items belong to at most one collection in v1 | ✅ Done. Migration backfills existing collection strings. CRUD is owner-only, name clashes rejected, deleting a collection keeps its items. `PUT /api/saves/{id}` moves an item. UI: Collections panel + item-dialog picker. 120 tests. **Open:** explicit collection ordering (currently alphabetical) |
| B2 | **Tags** table (replacing the current free-text tags) | Not started. Items still use `tags: string[]` on the client; no server tag model yet |
| B3 | **Full-text search** over title, creator, collection name, excerpt, article text, PDF text, transcript | ✅ Done. SQLite FTS5 with sync triggers and safe tokenisation (FTS operators neutralised); LIKE fallback for other databases. `GET /api/saves/search?q=` returns ranked items with snippets. UI uses server search when signed in, local filter otherwise. 135 tests. **Open:** MySQL FULLTEXT/Postgres tsvector indexes are not yet created (the fallback works but is unindexed) |
| B4 | **Dedupe by content hash as well as URL.** Same file saved from two URLs is one stored copy | Test: two URLs to the same file → one object, two items |
| B5 | **Quota.** 5 GB per user, computed from referenced cloud objects (not uploads). Enforced before a cloud copy is made. Returns a clear message with options (upgrade, delete, export) | ✅ Done. `QuotaService` charges each stored object once per user, even when several items share it. `GET /api/saves/usage` reports used/limit/remaining. At the cap the item keeps credit + text with status `quota` and a plain reason ("storage is full... remove an item or export"); no file is stored and nothing is silently deleted. 111 tests. **Open:** automatic enforcement for future audio (the hook is in WebCapture::store, ready to reuse) |
| B6 | **Quality options** on save: audio-only for talks, lower video quality. Stored per item | Audio-only save of a 60-min lecture stores ~15 MB, not ~600 MB |
| B7 | **Source re-check.** Scheduled job checks each `ready` item's source every ~30 days. If gone, item is flagged `source_missing`; our copy stays | A removed source flags the item; the file is still downloadable |
| B8 | **Export.** Zip with `manifest.json` (links, titles, credits, collections, tags, timestamps) plus files the user owns. Async job, download link emailed or shown | Exported manifest re-imports into a fresh account with the same items |
| B9 | **Account deletion** removes references, then unreferenced objects | Deleting a user leaves no orphaned cloud objects |

**Exit criteria:** a user can organise 500 items into collections, find one by a sentence in its transcript, hit the quota cleanly, and export everything.

### Phase C — Credit

Goal: public sharing carries provenance that cannot be removed.

| # | Work | Done when |
| --- | --- | --- |
| C1 | **Publish** a saved item or collection. Server copies `source_url`, `platform`, `creator` into the public record; the client cannot override them | Editing the client payload cannot change a published credit |
| C2 | **Share policy.** Default publish = credit + title + thumbnail + note/excerpt. Full media public only when the user marks it as their own work or the licence permits (stored flag, checked server-side) | Full-media publish is refused without the flag |
| C3 | **Share cards.** Public read endpoint returns credit metadata for link previews (Open Graph) | Pasting a shared link in WhatsApp shows title and creator |
| C4 | **Re-share provenance.** A re-share keeps the original creator and links to the first publication | Chain of two re-shares shows the original creator |
| C5 | **Takedown.** Report + remove flow with an audit log; credit cannot be stripped from a takedown copy | A removed item is hidden with a reason; the audit row remains |

**Exit criteria:** a published item keeps its credit through re-share, link preview, and export.

### Phase D — Communities

Goal: curated shared shelves, gated by membership.

| # | Work | Done when |
| --- | --- | --- |
| D1 | Models: categories, communities, memberships (`invited`, `requested`, `member`, `removed`), community shelves | Migrations and factories, tests for each state |
| D2 | Join flow: invite link or request; admins approve or decline | A non-member cannot read a community shelf (403, tested) |
| D3 | Admin role: create categories and communities, manage requests | Non-admin calls return 403 |
| D4 | Community posts and flat comments, all with provenance | Every community item shows source and creator |
| D5 | Moderation basics: remove a member, hide a post, audit log | Removed member loses access immediately |

**Exit criteria:** an invite-only community works end to end, and access is enforced on every read path.

### Phase E — Depth

Goal: search and summaries reach inside media.

| # | Work | Done when |
| --- | --- | --- |
| E1 | OCR for scanned PDFs (only when `pdftotext` returns almost nothing) | A scanned PDF becomes searchable |
| E2 | Full transcript search with timestamps; result links to the moment | A search result opens the video at the matching second |
| E3 | AI summaries over the user's own library only. Source text is never sent to train a shared model; the user can turn it off | Summary request uses only the caller's items (tested) |

### Phase F — Reach

Goal: installable app and Android-ready storage.

| # | Work | Done when |
| --- | --- | --- |
| F1 | Production hosting: MySQL or Postgres, R2 bucket, HTTPS, env-based secrets | Staging runs the same test suite against production drivers |
| F2 | Supervised services: web app, queue worker, scheduler (all restart on failure, logs kept) | A reboot brings everything back without manual steps |
| F3 | Backups: database daily, object store versioning | A restore drill succeeds once a month |
| F4 | Android: device file access API contract, same endpoints | Existing clients work unchanged |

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

## 6. Order of work from here

1. **A4 + A5** — fix the post URL and the redirect/rebinding gap. Small, and they close security holes before anything downloads files.
2. **A6 + A9** — download and store media. This is the largest step; after it, saves produce real files.
3. **A7 + A8** — transcripts and store-and-forward video to the device.
4. **A10–A12** — articles, PDFs, images.
5. **B1–B6** — collections, tags, search, dedupe, quota, quality options.
6. **B7–B9** — source re-check, export, account deletion.
7. Phases C–F in order, once B's exit criteria pass.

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
