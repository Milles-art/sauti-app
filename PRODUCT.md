# Madini — Product Brief

*Library-first. Social second. Written as the working definition of the product.*

> **Name:** the product is **Madini**. "Sauti" remains only as an internal code-name for the repository and API paths.

---

## One line

**Madini is a personal library for anything worth learning from — pull in a video, podcast, article, PDF, doc, or image from anywhere on the internet, keep it, find it again, and share it with credit.**

Not another feed you scroll and forget. A place where what you found stays found.

## The problem

Educational material is scattered across YouTube, TikTok, Instagram, X, Facebook, blogs, podcast apps, WhatsApp forwards, and random PDF links. People save it with a bookmark, a screenshot, a "watch later", or a DM to themselves — and then lose it. Links rot. Posts get deleted. Accounts go private. Three months later the thing you meant to learn from is gone, and you cannot even remember what it was called.

Existing social platforms are built to keep you scrolling, not to help you keep what you learned. Bookmark tools keep a link, not the thing. Note apps keep your notes, not the source.

## The idea, in one flow

1. **You find something.** A lecture on YouTube, a podcast episode, a thread, a research PDF, a recipe video, a conference talk.
2. **You paste the link.** Madini fetches the actual material — not just a bookmark — and files it in your library with its source, creator, and platform attached.
3. **It is kept properly.** Organized by type and collection, searchable by title *and by what is said inside it*, available offline, and protected from link rot.
4. **You share what is worth sharing.** Publishing an item to a community carries its source link, platform, and original creator with it automatically. Credit is structural, not a courtesy.
5. **Others save it into their own libraries.** The loop is learning, not engagement.

## Who it is for

- **Students and self-learners** collecting material for a course, a skill, or an exam.
- **Teachers and trainers** building shelves of material to hand to a class.
- **Creators and researchers** who need sources kept intact.
- **Anyone** who has ever sent themselves a link and never opened it again.

Primary device: phone first (that is where links are found), web as the workspace.

## Three pillars

### 1. Capture — the downloader
Paste a link and get the thing. Video, audio, podcast, article text, PDF, document, image gallery. If the platform allows retrieval, the file is stored. If it does not, the item still enters the library as a labeled link with full metadata — never a silent failure, never a fake success.

### 2. Keep — the personal library
The center of the app. Every saved item in one place: type, topic, collection, source, date saved, duration, size. Full-text search across articles, PDFs, documents, and auto-generated transcripts. Offline copies. Nothing disappears because someone else deleted their post.

### 3. Share — the social layer
Communities and posting exist to move good material between people. You can publish a saved item, or a curated collection, into a community. The source travels with it. Discussion happens around the material, not instead of it.

### 4. Learn — the guided layer
A library is only useful if someone works through it. A **Shelf** is an ordered set of saved items — a course-shaped view over the library, not a copy of it. It has a curator, a subject, lessons in order, per-learner progress and private notes. A shelf can stay private, be published to a community (members only), or be public. Publishing a shelf to the feed carries the curator, canonical URL and every lesson's source and creator — the social surface distributes material *and* the paths through it.

This is deliberately a lightweight learning layer, not an LMS: no grades, quizzes, certificates, live sessions or course catalogue. The research and full design are in `LEARNING_DESIGN.md`.

## Relationship to the app that already exists

The current frontend **stays**. The library is added alongside it, not swapped in for it.

**Kept as-is (no removal):**

- Home feed, Explore with category/keyword search, trending, creator profiles, post detail
- Auth pages (register/login/logout), likes, follows, comments, share dialogs
- The publish composer (text/image/audio/video + uploads)
- Light/dark themes, mobile navigation, loading/empty/error/retry states
- Placeholder screens (Communities, Notifications, Settings) remain until their own phase

**Added:**

- **Library** as a first-class destination, with collections, type/topic filters and search
- **Downloader** turned from a placeholder into the real ingestion screen
- "Save to library" on any post or link, and "Publish from library" in the other direction

**Priority changes, not deletions:**

- Navigation puts **Library** first; Home remains the social feed, one tap away.
- The feed becomes the distribution surface for saved material — a post can be a credited share of a library item.
- The rename to **Madini** was a copy-and-palette change, not a redesign: same layout, same features.

Nothing that works today gets deleted to make room for the library.

## What can be saved

| Type | Examples | How it is captured |
| --- | --- | --- |
| Video | YouTube, TikTok, Instagram, X, Facebook, Vimeo | yt-dlp + ffmpeg, quality/size rules applied |
| Audio / podcast | Podcast RSS, SoundCloud, audio posts | RSS enclosure or yt-dlp; audio-only extraction |
| Text / article | Blogs, news, threads, web pages | HTML → readable text + lead image, source kept |
| PDF / document | Papers, syllabi, slides, guides | Direct file fetch, stored, text extracted for search |
| Images | Galleries, infographics, diagrams | yt-dlp / gallery-dl, metadata preserved |

Each type has different rules for size, allowed formats, and what "complete" means. A PDF is complete when the file is stored and its text is indexed. A video is complete when the media plays back locally.

## The library

- **Collections** — the main organizing unit. "Biology 201", "Swahili podcasts", "Things to read Sunday".
- **Types and topics** — filter by video / audio / text / PDF / image, plus tags.
- **Search that reaches inside** — titles, creators, article text, extracted PDF text, and transcripts, so you find a clip by a sentence spoken in it.
- **Offline** — mark items for download; the PWA keeps them playable without a connection.
- **Nothing rots** — the app keeps its own copy (on the device for video, in the cloud for everything else) and periodically re-checks the source; if the original disappears, your copy remains and is flagged.
- **Dedupe** — the same link saved twice is one item, not two.
- **Quotas** — visible per-user storage limits, with audio-only and lower-quality options so a library stays affordable.
- **Export** — your library leaves with you (links + files manifest). An archive you cannot export is not really yours.

## Sharing with credit

Credit is a required field, not a checkbox:

- Every public item stores and displays **source URL, platform, and original creator**.
- Republishing someone else's full media publicly is **not** the default. Default share = credited link + title + thumbnail + your note, or a short excerpt.
- You may publish the full file publicly only when it is your own work or the license permits it.
- Community posts always show provenance, including when re-shared from another member.
- Removing credit is not an option the UI offers.

## Communities

- Two levels: **Category → Community** (e.g. Science → Physics Learners).
- **Join to see and post.** Membership is the access rule, not a label.
- **Entry is by invite or approval** — communities are curated, not a free-for-all.
- A community is a shared shelf: saved items, collections, and discussion around them.
- Admins create categories and communities and manage membership requests.
- Comments are flat. No nested threads, no reaction sets.

## Principles

1. **Library first.** Every screen decision favours keeping and finding over scrolling.
2. **Capture what is capturable; be honest about what is not.** `ready`, `link_only`, `failed` — always visible, never disguised.
3. **Credit is structure.** Provenance is stored data, not a text field someone remembers to fill.
4. **No lock-in.** Export exists from day one.
5. **Calm by default.** Chronological, no ranking algorithm, no infinite scroll pressure, no dark patterns.

## Non-goals for v1

Direct messages · algorithmic feed · reaction sets · nested comment threads · payments or subscriptions · native iOS · live streaming · scraping private or DRM-protected content.

## How capture works

```
paste link
  → identify source type
  → probe metadata (title, creator, platform, duration, thumbnail, formats)
  → choose format under size/quality rules
  → download → merge/transcode → thumbnail → hash
  → extract text (article/PDF) or transcript (audio/video)
  → index → appears in Library
```

Every item ends in one of three honest states:

- **ready** — media stored and playable offline
- **link_only** — metadata captured, media unavailable (blocked, DRM, private, too large); still searchable and still in the library
- **failed** — with a stated reason and a retry path

The engine must be updatable independently (platforms change constantly), and fetch workers must run on egress that platforms do not treat as abusive. A user's own account cookies are never collected.

## Where the bytes live — hybrid storage

Heavy media does not go into the cloud by default. The library does.

| Content | Lives on | Why |
| --- | --- | --- |
| Video (heavy) | **User's device first** | 600 MB–2 GB per lecture; this is what makes cloud bills |
| Audio / podcast | Cloud | 15–30 MB; needed cross-device and for transcripts |
| PDF / document | Cloud | Small, needs text extraction for search |
| Article / image | Cloud | Tiny |
| Metadata, thumbnail, transcript, provenance | **Always cloud** | A few KB — this is what makes it a library |

**Video capture is store-and-forward, not cloud storage:**

```
worker extracts the file → streams it to the device → device keeps it → worker deletes its copy
```

Why a worker is involved at all: platforms block cross-origin fetches and bot-check browsers, so the device cannot pull the source directly. The file passes through our server for seconds and is not retained.

The server keeps the **transcript** (a few KB) generated during the transfer. That means search inside a two-hour lecture works on any device for effectively $0, while the video itself plays only where it is stored.

**Honest limits this creates**

- A video-only item is device-bound: new phone or cleared browser data loses the file, not the reference.
- Every item is labelled **"On this device"** or **"In your library"** — never implied to be available everywhere.
- On first video save, request persistent storage (`navigator.storage.persist()`) and show remaining device space (`navigator.storage.estimate()`).
- Export (Downloads folder, or a chosen folder on desktop) is the backup story.
- A cloud copy of a video is opt-in and counts against the quota.

## Storage policy

*Cloud quota locked at 5 GB free. Video is device-first, so the cloud bill is small.*

**Assumptions.** A 10-minute 1080p video ≈ 150 MB; a 40-minute lecture ≈ 600 MB; a 60-minute speech podcast as audio ≈ 15–30 MB; a PDF ≈ 5 MB; an article with images ≈ 1 MB; a 10-image gallery ≈ 20 MB.

**Rule 1 — store one copy, globally.** Cloud files are content-addressed by SHA-256. If 200 members save the same PDF, one file is stored and referenced 200 times.

**Rule 2 — normalise on ingest.** Downscale anything above 1080p, re-encode video to H.264/AAC at a quality that is visually equal for screen content, store speech audio as Opus mono. Roughly halves video size with no practical loss; originals are not kept, except for the user's own uploads. (Applies to the device copy and to opt-in cloud copies.)

**Rule 3 — offer audio-only for talks.** A 60-minute lecture as audio is ~15 MB instead of ~600 MB. This is the cheapest way to keep a lecture searchable and cross-device.

**Rule 4 — never silently delete.** At the cap the user gets options: upgrade, delete, or export. Untouched items older than ~12 months may move to R2 Infrequent Access (≈33% cheaper storage, but a $0.01/GB retrieval fee and a 30-day minimum), so only worth it for large, genuinely dormant video — not a v1 concern.

**Rule 5 — egress decides the provider.** A library that is *reopened* streams constantly. Cloudflare R2 has zero egress and is S3-compatible: $0.015/GB-month standard, free tier 10 GB-month plus 1M Class A / 10M Class B operations per month. S3-class egress (~$0.09/GB) can cost 10× the storage bill at 3 views per item. Choose R2 for production, local disk for development.

**Cloudflare Stream is not the answer for this product.** It bills by video *duration*, not file size: ~$5/month per 1,000 minutes stored, plus $1 per 1,000 minutes delivered. A library is long-tail, indefinite retention, so that model compounds badly — the same 5 TB that costs ~$75/month on R2 costs ~$1,700/month on Stream. Stream suits a small curated catalogue with live streaming; R2 suits an archive.

**Illustrative cost.** With video off the cloud, 1,000 users holding audio, PDFs, documents, images, thumbnails and transcripts fit comfortably inside 5 GB each: worst case 5 TB ≈ **$75/month**, realistic usage far less. Media-heavy video never enters that figure.

## Technical shape

Laravel API (Sanctum auth, queues for ingestion), React + TypeScript PWA frontend, SQLite for development and MySQL/Postgres for production. Cloud media on an S3-compatible store (Cloudflare R2 in production, local disk in dev). Device media in the browser's **Origin Private File System** (OPFS) for the PWA, app-private storage for the future Android build. Ingestion workers: yt-dlp, ffmpeg, pdftotext, readability extraction, transcription.

## Roadmap

| Phase | Deliverable |
| --- | --- |
| **A — Capture** | `saved_items` model, `POST /api/saves`, queue job, yt-dlp/ffmpeg pipeline, three states, PDF/document handler, **store-and-forward video to device (OPFS) with persistent-storage request** |
| **B — Keep** | Library screen, collections, type/topic filters, full-text search, "On this device" labels and device-space display, cloud quota, dedupe, export |
| **C — Credit** | Publish a saved item or collection with locked provenance, credited share cards |
| **D — Communities** | Category → Community, member-gated shelves, flat discussion |
| **E — Depth** | Transcripts in search, OCR for scanned PDFs, search inside audio/video, AI summaries over *your own* library |
| **F — Reach** | Installable PWA polish, then Android packaging with real file access |
| **G — Learning layer** | Ordered Shelves over the library, enrollment, progress, private lesson notes, publish/share shelves with locked credit |

## How we know it works

- **Save success rate** per platform, and the `link_only` ratio — tells us where capture is weak.
- **Retrieval rate** — the share of saved items opened again after 7+ days. This is the real proof: a library that is never reopened is a graveyard.
- **Return usage** — people coming back to *find*, not to scroll.
- **Credited shares** — public items carrying intact provenance.
- **Export usage** — trust signal, not a failure.

## Decisions

**Locked**

1. **Name:** Madini. (The repo and API keep the `sauti` code-name; the UI and product name are Madini.)
2. **Library scope:** strictly personal in v1. A shared shelf is *not* a v1 feature; if added later, it is an explicit opt-in the owner makes for a collection, never a default.
3. **Default public share:** credited link + title + thumbnail + your note, or a short excerpt — not the full media file.
4. **Communities:** invite or approval to join, member-gated content.
5. **Video is device-first.** Store-and-forward to the user's device; the cloud keeps metadata, thumbnail, transcript and provenance. A cloud video copy is opt-in and counts against quota.
6. **Cloud quota:** 5 GB free per user (audio, documents, images, transcripts, thumbnails).
7. **Brand palette:** green is the canvas — a light green background in light mode, deep green-black in dark mode, with near-white cards. One saturated teal-green accent (`--trust`) is reserved for captured/saved provenance; everything else stays neutral. Contrast checked at AA or better. One desaturated ochre (`--progress`) is added as a **status** colour only, for learning progress and completion — it is not a second brand accent, and it is always paired with text or an icon so it never carries meaning alone.

**Open**

7. Paid plan in v1, or free-only with a hard limit until there is demand?
