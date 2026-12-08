# Madini — Adjacent Systems Research & Gap Analysis

*Prepared 16 Nov 2026. Read-only research; no application code was changed.*

**Status note (19 Nov 2026):** implementation has progressed since this research was prepared. Since the first status pass, the licence/provenance fields (S1), device-storage honesty (S4), export + importers (S2), capture-health and retrieval telemetry (S3), Web Share Target (S5), cross-type search with timestamps (S6), credited share cards (S7), retrieval mechanics (S8) and the community/learning foundations (S9) have all been built — now as ordered Shelves with enrollment, progress, private notes and credited feed sharing (see `LEARNING_DESIGN.md`). C2PA export metadata remains a future option. See `BACKEND_PLAN.md` for the current phase-by-phase status.

**Question this answers:** which systems are related to Madini, where do they stop short,
and what should Madini do about it?

**Method / caveat.** The web-search integration was unavailable during this research, so this is
built from primary sources fetched directly: official project READMEs, MDN, Wikipedia, the C2PA
site, plus DuckDuckGo HTML results for current discourse. Sources are listed in §7. A few of the
DDG hits are vendor blogs and support threads — those are used only as *directional signal*
(e.g. "users report X"), never as hard statistics. Where a claim is statistical, it cites a
study or official doc.

---

## 1. Baseline: what Madini is claiming

From `PRODUCT.md` and `BACKEND_PLAN.md`:

- **Library-first, social second.** A personal library for anything worth learning from.
- **Three pillars:** Capture (fetch the actual file, not just a bookmark), Keep (collections,
  filters, full-text search *inside* content, offline, dedupe, quota, export), Share (communities
  with structural credit).
- **Locked principles:** credit is stored data (`source URL + platform + original creator`);
  honest states `ready` / `link_only` / `failed`; video is **device-first** with store-and-forward
  to OPFS while the cloud keeps only metadata/thumbnail/transcript; 5 GB cloud quota; export
  from day one; chronological and calm, no algorithmic feed.
- **Key KPIs:** save success rate per platform, `link_only` ratio, **retrieval rate** (items
  reopened after 7+ days), credited shares, export usage.
- **Current build:** Phases A1–A12 plus B1, B3 and B5. Saves API, ingestion queue,
  `UrlGuard`/`EgressProxy`, systemd worker, canonical credited post saves, video capture
  (yt-dlp + ffmpeg), caption-derived transcripts, article/PDF/image handlers, store-and-forward
  video to OPFS, collections, SQLite FTS5 full-text search, and a 5 GB per-user quota are done,
  with server sync replacing localStorage fixtures. Not built: audio capture, tags, dedupe,
  source re-checks, export/import, account deletion, communities, publish-with-credit, the
  S3/R2 store driver, and production hosting.

---

## 2. The landscape

### A. Read-it-later / bookmarking

| System | What it does well | Where it stops |
| --- | --- | --- |
| **Pocket** (Mozilla) | Reader view, tags, offline sync, 17M users / 1B saves (2015) | **Shut down 8 Jul 2025** (announced 22 May 2025; exports until 8 Oct 2025; accounts then deleted). Article-only, no media capture, no provenance model, no user-owned copy. |
| **Omnivore** | Highlighting, notes, search, PDF, TTS, offline, native iOS/Android, browser extensions, Logseq/Obsidian plugins, "we want it to be more social" | **Cloud app deprecated Nov 2024**; now self-host only. Text-first. |
| **wallabag** | Self-hostable, article extraction (Graby/php-readability), Android/iOS apps, extension | Articles only. No media, no provenance, no social. |
| **Karakeep** (prev. Hoarder) | Bookmark-everything; **full-text + semantic search**; LLM auto-tagging/summarisation (local Ollama supported); **OCR**; full-page archival via monolith; **auto video archiving via yt-dlp**; highlights; mobile offline reading; RSS auto-hoarding; rule engine; collaboration on lists; Chrome/Firefox/Safari extensions + iOS/Android apps; **importers from Pocket, Omnivore, Linkwarden**; REST API; SSO | Self-hosting-first (needs a server). No credit/provenance data model, no device-first storage economics, no social feed. |
| **Linkwarden** | Screenshot + PDF + single-HTML per link **explicitly to fight link rot**; Wayback Machine snapshot; reader view with highlights/annotations; local AI tagging; collections/sub-collections; collaboration with per-member permissions; public sharing; native iOS/Android; full-text search; iOS Shortcut; API keys | Webpage-centric. No video/audio capture, no structured provenance, no device-first media, no feed. |
| **Raindrop / Instapaper** | Polished bookmarking, images/files (Raindrop) | Raindrop is not self-hostable; neither is a media archiver; neither models credit. |
| **ArchiveBox** | The deepest archiver: HTML, single-file HTML, screenshot, PDF, DOM dump, **WARC**, article text (Readability), favicon/headers, **media via yt-dlp with subtitles + metadata**, git clones, archive.org redundancy; durable plain files/SQLite; CLI + REST + Python API; scheduled imports; iOS/Android/macOS apps with **share-menu capture**; Docker/uv/brew/apt | Self-hosted, Docker/CLI-heavy, no consumer social layer, no credit model, no phone-first UX. |

### B. Self-hosted media archiving

**TubeArchivist** is the closest technical cousin to Madini's ingestion pipeline:
yt-dlp downloads, Elasticsearch indexing, **subtitle download & indexing (Feb 2022)**, full-text
search (v0.2, 2022), playlists, per-channel settings, SponsorBlock, backup/restore, comments
archival, browser extension, Plex/Jellyfin plugins.

Its README is unusually candid and useful here:
- *"Every limitation of yt-dlp will also be present in Tube Archivist. If yt-dlp can't download or
  extract a video for any reason, Tube Archivist won't be able to either."*
- *"There is no flexibility in naming of the media files."*
- Requires Docker, Elasticsearch and Redis; ~2 GB RAM minimum, ~4 GB for mid/large installs.
- Roadmap still **open**: audio download, podcast mode, multi-language support, custom
  searchable notes, per-user videos/channels.
- YouTube-only by design (channel subscriptions), not "paste any link from anywhere".

### C. Platform-native saves (the thing users actually use today)

YouTube Watch Later, TikTok/Instagram/X saves. Reported problems in 2025–2026 coverage and
support threads: a bug in Aug 2026 that hid or wiped saved videos and produced "playlist does not
exist" errors; deleted, private and region-blocked videos remain as **unplayable placeholders**;
no export of the actual media; no portable library. *(Directional — vendor/support reports, not
measured data.)*

### D. Learning platforms and open educational resources

- Course platforms (Coursera, Udemy, Skillshare) are **closed catalogues**: you consume their
  content, you cannot bring a TikTok lecture, a colleague's PDF, or a WhatsApp forward into your
  library, and there is no export of "your library" as a portable object.
- **OER Commons** describes itself as "a public digital library of open educational resources…
  explore, create, and collaborate with educators around the world". The OER world solved a
  problem Madini cares about: **Creative Commons licences make attribution and reuse
  permissions machine-readable** (e.g. CC BY requires credit; CC BY-SA, NC and ND add
  constraints). This is the closest existing analogue to "credit is structure" in education.

### E. Social curation

Pinterest / Are.na / Glasp-style products are good at discovery and shared boards, but
provenance is a link in a caption rather than a required field, and the surface is
engagement-optimised rather than retrieval-optimised.

---

## 3. Where the field has left gaps — Madini's real openings

Ranked by how defensible the gap is.

1. **Credit/provenance is nobody's data model.** Not one of Karakeep, Linkwarden, wallabag,
   ArchiveBox or TubeArchivist stores `source URL + platform + creator + licence` as required,
   server-authoritative fields. Madini already does (the `SavedItem` model and the A4/A5
   "credit from the database, not the client" work). This is the single clearest opening.
2. **Storage economics / device-first video.** Every capable archiver is **server-first**
   (self-hosted disk or cloud). None streams a video through a worker to the user's device and
   keeps only the transcript in the cloud. Madini's hybrid model is genuinely unusual in this
   set — see the risk in §5.1 before leaning on it.
3. **Honest failure states.** Competitors either fail silently or leave dead placeholders
   (Watch Later). `ready` / `link_only` / `failed` with a stated reason and a retry path is a
   real UX differentiator, especially given how fragile yt-dlp is in 2026.
4. **Retrieval as the goal.** The read-it-later category is widely criticised as a "graveyard" /
   "save and forget" — a whole genre of 2026 post-mortems exists (directional, vendor blogs).
   PRODUCT.md's **retrieval rate** KPI is a rare explicit commitment to the opposite. Nobody in
   the comparison set is optimising for "did you find it again in three months".
5. **Survival / no lock-in.** Pocket (17M users) and Omnivore Cloud both disappeared within
   roughly 18 months of each other. Link rot is measured, not hypothetical: Pew found **38% of
   pages from 2013 were missing by 2023**, **54% of English Wikipedia articles** had a dead link
   in references, and **23% of news articles** linked to a dead URL; a NYT 1996–2019 study found
   a ~15-year link half-life plus **13% content drift** (working links no longer leading to the
   original content); a 2013 study found **49% of links in US Supreme Court opinions dead**.
   "Export from day one + your own copy" is a trust story competitors structurally cannot tell.
6. **Licence awareness.** OER has CC licensing; none of the bookmark/archiver tools carry a
   licence field. Madini's locked decision — "publish the full file only when it is your own
   work or the licence permits" — cannot be enforced without it.
7. **Phone-first capture.** Most serious competitors are desktop/self-host/Docker-first. A few
   have closed the gap (Linkwarden's iOS Shortcut and native apps, Karakeep's mobile apps and
   extensions, ArchiveBox's share-menu apps), so this is now table stakes rather than a
   differentiator — but it still separates Madini from TubeArchivist/ArchiveBox core UX.

---

## 4. Where Madini is behind (honest assessment)

The capture technology itself is **not** a moat. Competitors already ship:

- **Full-text and semantic search**, AI tagging/summaries, OCR, highlights/annotations, reader
  view (Karakeep, Linkwarden, Omnivore).
- **Multi-format durability** (PDF, screenshot, WARC, single-file HTML, subtitles) and subtitle
  search (ArchiveBox, TubeArchivist). Madini's A7 transcripts only just landed.
- **Collections, collaboration, permissions, public sharing, SSO, RSS, native mobile apps,
  browser extensions, importers** (Karakeep, Linkwarden). Madini now has server-backed
  collections, FTS search, quota and server sync for the library, but communities are still
  Phase D and there are no tags, dedupe, export/import or public sharing yet.
- **Operational maturity.** Madini has no production deployment (SQLite dev only), no cloud
  store driver (local disk only), and no audio/podcast capture. The dev-config drift noted here
  has been corrected: `vite.config.ts` now proxies `/api` → `:8000` to match the API README,
  `.env` uses `APP_NAME="Madini"`, and the queue worker unit is named `madini-queue.service`.
  Vite remains hard-bound to `:5190`.

**Implication:** do not position Madini as "we can download a video" — Karakeep, ArchiveBox and
TubeArchivist already can. Position it as **what happens to the material afterwards, and who
gets credit**. The defensible assets are the credit model, the honest states, the retrieval
metric, and the portability promise. Everything else is catch-up.

---

## 5. Risks the research surfaced

### 5.1 iOS storage eviction directly threatens "nothing rots" / device-first video — HIGH

MDN's Storage quotas and eviction guide states:

- **Safari proactively evicts data**: with cross-site tracking prevention on, if an origin has
  no user interaction (click/tap) in the last **seven days** of browser use, its script-created
  data is deleted.
- When eviction happens, **all** of the origin's data (IndexedDB, Cache API, OPFS) is deleted
  at once — not partially.
- `navigator.storage.persist()` is a *request*: Safari and most Chromium browsers
  **automatically approve or deny it based on the user's interaction history, with no prompt**.
  The browser may simply refuse.
- `navigator.storage.estimate()` returns an **estimate**, not the actual usage.

Since v1 explicitly excludes native iOS and is "phone first", a video-only item on an iPhone
PWA can be silently lost after a week of not opening the app. That contradicts
"nothing rots / your copy remains". The brief already asks for `persist()` and `estimate()`, but
the code should treat device storage as a **cache**, never as the only copy.

### 5.2 yt-dlp is a permanently moving target — HIGH

2026 troubleshooting coverage and open yt-dlp issues (#13067, #17404) describe HTTP 403s,
SABR-based blocking, "Sign in to confirm you're not a bot", nsig failures and format errors
that are really auth errors. TubeArchivist states plainly that every yt-dlp limitation is its
limitation. `BACKEND_PLAN.md` already says "the engine must be updatable independently" — that
needs to be an operational commitment, not a note: version pinning, fast update path,
per-platform success-rate telemetry, and `link_only` as a graceful, well-designed outcome.

### 5.3 Copyright / terms of service — MEDIUM

Downloading and publicly re-sharing full media is legally sensitive. The self-hosted competitors
avoid it by being personal archives. Madini's Phase C public sharing needs the locked default
(credited link + title + thumbnail + note, or short excerpt) enforced **server-side**, a licence
field, and the takedown path already listed in `BACKEND_PLAN.md` §C.

### 5.4 "Save and forget" — MEDIUM

The category's dominant failure mode is a library nobody reopens. The retrieval-rate KPI is
correct but needs product mechanics behind it (Phase B collections/search, Phase E transcript
search), not just measurement.

---

## 6. Suggestions (prioritised, mapped to the roadmap)

### Tier 1 — cheap now, expensive later (do before / during Phase A8–B)

| # | Suggestion | Why / where |
| --- | --- | --- |
| **S1** | **Add `license` and `attribution` fields to `saved_items` now.** Machine-readable CC licence, source URL, creator, platform, `captured_at`, and a `provenance_verified` flag. Cheap as a migration today, painful once data exists. | Closes gap §3.1/§3.6; enables the locked "publish only if licensed" decision in Phase C. Borrow OER/CC vocabulary rather than inventing a schema. |
| **S2** | **Make export real, documented and early — and add importers.** JSON manifest + files in a stable format; import from Pocket / Omnivore / Karakeep / Linkwarden exports. | Karakeep already imports from dead competitors; Pocket + Omnivore migrations created a ready audience. This is the anti-lock-in story made concrete (`PRODUCT.md` principle 4). |
| **S3** | **Instrument save success rate per platform + `link_only` ratio in code**, with a small "capture health" view. | These are already KPIs in `PRODUCT.md` but not implemented. Turns §5.2 fragility into trust instead of surprise. |
| **S4** | **Fix the device-first honesty gap.** Check `navigator.storage.persisted()` (not just request `persist()`), label device-only items explicitly, and nudge "back up / export" on Safari. Never claim a device copy is permanent. | Directly addresses §5.1. Small frontend change in `library.ts` / `library-ui.tsx`, where `devicePersisted()`/`deviceStorage()` already exist. |
| **S5** | **Add a Web Share Target / share-sheet capture path** to the PWA. | Competitors have extensions, native apps and shortcuts; "phone first" requires paste-from-anywhere to work from the OS share menu, not only inside the app. |

### Tier 2 — Phase B / C

| # | Suggestion | Why / where |
| --- | --- | --- |
| **S6** | **Make search *cross-type*, not just full-text.** FTS5 over title/creator/article text/PDF text/transcript, but the differentiator should be one query hitting video transcripts, PDFs and podcasts *together*, returning the matched sentence with a timestamp/credit link. | Karakeep and TubeArchivist already do full-text/subtitle search; plain FTS is catch-up. A7 transcripts make this feasible now. |
| **S7** | **Credited share cards with non-removable, server-shaped provenance**, default share = credited link + title + thumbnail + note (enforced server-side, as A4/A5 already do for post saves). Consider **C2PA Content Credentials** metadata on exports rather than a proprietary provenance format. | C2PA is an open standard ("a nutrition label for digital content") with a steering committee including Adobe, BBC, Google, Meta, Microsoft, OpenAI, Sony and TikTok. Aligning early avoids a migration later. |
| **S8** | **Build retrieval mechanics, not only a metric**: gentle resurfacing, "reopened after 7 days" signals, ordered shelves, notes on why you saved it. | Answers §3.4 / §5.4 — the graveyard problem is the category's main unresolved failure. |
| **S9** | **A lightweight learning layer, not an LMS.** Given the "online learning platform where people share ideas and learn" framing: ordered collections/shelves with progress and notes, and a teacher sharing a shelf with a class. Reuse OER-style CC licensing, not a course catalogue. | Fits "library-first"; ties Phase B collections to Phase D communities without adding courses, enrollments or instructors (which the docs make non-goals). |

### Tier 3 — positioning / strategy

| # | Suggestion |
| --- | --- |
| **S10** | Position against two documented failure modes: *"we don't keep your links, we keep the thing — with credit"* and *"if we ever shut down, your library leaves with you"*. Both are backed by Pocket/Omnivore shutdowns and link-rot studies; competitors cannot credibly claim either. |
| **S11** | Keep the hosted + device-first hybrid as the accessibility advantage over an all-self-hosted competitor set — but publish a documented self-host/export escape hatch so the promise is credible. |
| **S12** | Resolve the open "paid plan in v1?" decision using competitor evidence: Karakeep Cloud, Linkwarden Cloud, wallabag.it, Instapaper and the former Pocket Premium all monetise hosted convenience. Device-first video already removes the main cost driver, so a free tier with a hard 5 GB cap is defensible. |

### If only three things get done next

1. **S1** — licence/provenance fields (structural, cheap now).
2. **S4** — device-storage honesty (prevents a promise the platform cannot keep).
3. **S2** — export + importers (the clearest, most marketable differentiator).

---

## 7. Sources

| Source | Used for |
| --- | --- |
| `PRODUCT.md`, `BACKEND_PLAN.md` (this repo) | Product claims, phases A–F, KPIs, locked decisions |
| Wikipedia, *Pocket (service)* — `https://en.wikipedia.org/wiki/Pocket_(service)` | Shutdown dates, export window, user base, article-only feature set |
| Wikipedia, *Link rot* — `https://en.wikipedia.org/wiki/Link_rot` | Pew 38% / 54% / 23%, NYT half-life + 13% content drift, Supreme Court 49%, 2013 BMC study |
| Karakeep README — `https://github.com/karakeep-app/karakeep` | Feature list, alternatives, importers, AI/search/OCR/archival |
| Linkwarden README — `https://github.com/linkwarden/linkwarden` | Screenshot/PDF/HTML preservation, collaboration, permissions, mobile apps |
| ArchiveBox README — `https://github.com/ArchiveBox/ArchiveBox` | Multi-format outputs, yt-dlp media + subtitles, share-menu apps, durable formats |
| TubeArchivist README — `https://github.com/tubearchivist/tubearchivist` | Subtitle indexing, full-text search, yt-dlp limitation quote, open roadmap, Docker/Elasticsearch requirements |
| Omnivore README — `https://github.com/omnivore-app/omnivore` | Cloud deprecation Nov 2024, feature list |
| wallabag README — `https://github.com/wallabag/wallabag` | Article-only read-it-later scope |
| MDN, *Storage quotas and eviction criteria* — `https://developer.mozilla.org/en-US/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria` | Safari 7-day proactive eviction, whole-origin deletion, quota numbers, `estimate()` caveat |
| MDN, *StorageManager.persist()* — `https://developer.mozilla.org/en-US/docs/Web/API/StorageManager/persist` | persist() is a request the browser may refuse |
| C2PA — `https://c2pa.org/` | Content Credentials open provenance standard, steering committee |
| Creative Commons / OER Commons (via DDG HTML results) | OER Commons definition, CC licence/attribution model |
| DDG HTML results: YouTube Watch Later coverage (Android Authority / Android Police, Aug 2026; Google support threads; tidywl) | Reported save-loss and dead-placeholder problems — directional |
| DDG HTML results: 2026 yt-dlp 403/SABR/bot-check posts and yt-dlp issues #13067, #17404 | Ingestion fragility — directional |
| DDG HTML results: "Read It Later Is Broken" / "graveyard" posts (unit.app, memx.app, slax.com) | Category discourse on save-and-forget — directional, vendor content |
