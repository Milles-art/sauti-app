# Madini — Learning Platform Design

*Research and design, 20 Nov 2026. Sources are primary product pages and documentation fetched directly; the search integration was unavailable. This document describes what to build and why. Product rules still live in `PRODUCT.md`.*

---

## 1. What learning platforms actually look like

| Platform | Structure the learner sees | What it does well | Where it stops for Madini |
| --- | --- | --- | --- |
| **Canvas LMS** | Course → Modules → items; Gradebook, SpeedGrader, calendar/to-dos, discussions, mobile apps | Clear ordered modules; progress and feedback visible; roles (teacher/student); accessibility is a stated non-negotiable | Closed institution catalogue; nothing from outside the course can be brought in; content is not portable |
| **Moodle LMS** | Course → sections → activities; completion tracking, quizzes, forums, WCAG 2.2 AA, offline app | Flexible, open-source, accessible; self-paced or instructor-led; reusability is a core design goal | Docker/CLI-heavy for self-hosting; still a closed course container; no social distribution loop |
| **Coursera** | Specialization / Professional Certificate → courses → modules; "continue where you left off", career outcomes | Strong goal framing, credentialing, employer alignment, polished progressive disclosure | Closed catalogue of partner content; you cannot import a lecture found on YouTube; no export of "your learning" |
| **edX** | Course / XSeries / MicroMasters / degree → units; verified certificates, global learner community | Same as Coursera plus open-edX lineage and micro-credentials | Same closed-catalogue limit |
| **OER Commons** | Resources → curated Collections → Hubs and Groups; CC licensing, "Build. Save. Collaborate." | The closest analogue to "credit is structure": machine-readable CC licences, remix, groups, public/private collaboration | Library/discovery first, not a guided learning sequence; no personal progress through an ordered path |
| **LMS research (Wikipedia, citing Long 2004 and later studies)** | Courses, modules, roles, assessment, feedback, analytics dashboards | Progress tracking and communication are the defining features; consistent layout improves accessibility; reusability lowers cost | A negative LMS experience produces "a passive, un-engaging experience" — the exact failure mode Madini must avoid |

**Common grammar across all of them:** a *course/shelf* holds an *ordered sequence* of *lessons*; the learner sees *where they are*, *what is next*, and *their own notes/progress*; the teacher sees *enrollment and completion*. That grammar is what Madini currently lacks — the library stores items but has no sequence, no "next", no progress.

**The gap no one fills:** every serious platform is a closed catalogue. You cannot bring a TikTok lecture, a WhatsApp forward, a random PDF or a podcast episode into Coursera, edX, Canvas or Moodle as a first-class lesson. OER Commons has licensing but not guided progression. Madini already has capture, provenance and a social feed — adding the LMS grammar on top makes it the only option that is both a personal archive *and* a place to actually learn through material shared by other people.

---

## 2. Design: a lightweight learning layer, not an LMS

We are **not** building enrollments, grades, instructors, quizzes, live sessions, SCORM or certificates. We are adding the smallest structure that turns a pile of saved material into a path someone can follow.

### The core object: a Shelf

A **Shelf** is an ordered set of saved items with a title, purpose and progress. It is a *course-shaped view over the library*, not a copy of the material.

```
Collection (what you keep)          Shelf (how you learn)
  - unordered                         - ordered lessons
  - private                           - can be published to a community
  - no progress                       - per-learner progress + notes
  - no "next"                         - "Continue learning" on home
```

A teacher builds a shelf from their own library: pick items, put them in order, add a one-line instruction per lesson. Publishing a shelf to a community lets members enroll in one tap. Every lesson still carries its source, platform and creator — the credit travels into the learning context.

### Learner experience

1. **Learn (home)** — "Continue learning": cards for shelves you are in, each showing `3 of 8 lessons`, a progress bar and the title of the next lesson. Big primary action: **Continue**.
2. **Shelf page** — ordered lesson list with type icons, duration, credit line, completion ticks. A side panel shows your private notes for the current lesson. Mark complete/open lesson updates progress.
3. **Lesson** — opens the saved item exactly as today (transcript, offline video, source link, summary). Completion is a deliberate tap, not a scroll-time guess.
4. **Discover** — published shelves from communities you belong to, with curator, subject, level and estimated time.
5. **Feed stays** — the social surface is now the *distribution* mechanism: a post can share a credited item **or a whole shelf**. Published shares appear in a "Shared with credit" strip on Home (`GET /api/publications`), alongside the seeded posts. Each card has **Save to library**, so the loop closes: someone else's find becomes yours with its credit intact. Re-sharing a shelf keeps the original curator and the credit of every item inside it.
6. **Fork, don't copy bytes** — a shared shelf can be copied into your own shelves. Lessons become honest `link_only` items carrying the original credit and text; no media is duplicated. The learner can upgrade any item later by re-saving it with fetch enabled.
7. **Retrieval, not just measurement** — Learn shows a calm "Worth revisiting" section: items saved 7+ days ago and not opened in 14 days. Opening one records the retrieval signal and clears the nudge.

### Teacher / curator experience

- Turn any collection into a shelf (or build from scratch), reorder lessons, add instructions.
- Publish privately → to one community → publicly. Community publication is opt-in and can require membership.
- See enrollment and completion counts (aggregate, calm analytics — no ranking of learners).

### Principles carried over from `PRODUCT.md`

- **Credit is structure.** Every lesson in a published shelf renders source URL, platform and creator; the client cannot edit them.
- **Library first.** A shelf references library items; it never duplicates media or breaks the export promise. Export manifest gains a `shelves` section.
- **Calm by default.** Chronological/ordered, no algorithm, no streaks-as-pressure, no likes on progress.
- **Portable.** Shelves are included in the export manifest and re-importable as links.
- **Honest.** An item whose source is gone still stays in the shelf flagged `source_missing`; the teacher can replace it.

---

## 3. Implementation plan (this session)

**Backend**
- Migration + models: `learning_paths`, `learning_path_items`, `enrollments`, `lesson_progress`, `lesson_notes`.
- `LearningPathController`: CRUD, lesson add/reorder/remove, publish, enroll, progress, next lesson, personal notes, aggregate stats.
- Access rules: `private` (owner only), `community` (owner + members of the linked community), `public` (any signed-in user). 403 tested on every read path.
- Export manifest gains `shelves`.
- Feature tests for ordering, enrollment, progress, gating, notes and export.

**Frontend**
- "Learn" becomes the first destination; Home feed remains one tap away.
- `LearningPage` (continue + discover + create) and `ShelfPage` (ordered lessons, progress, notes, enroll).
- API client types + methods; styles consistent with the green palette.

**Deliberately out of scope:** quizzes, grades, certificates, live sessions, SCORM/xAPI, instructor dashboards beyond counts, algorithmic recommendations.

---

## 4. Sources

| Source | Used for |
| --- | --- |
| `https://www.instructure.com/` (Canvas) | Course/module grammar, SpeedGrader, gradebook, to-do/calendar, accessibility stance, mobile apps |
| `https://moodle.com/lms/` | Course/section/activity structure, completion tracking, WCAG 2.2 AA, offline app, reusability |
| `https://en.wikipedia.org/wiki/Learning_management_system` | LMS definition, roles/enrollment, assessment, feedback, analytics, "passive, un-engaging experience" finding, market context |
| `https://www.coursera.org/` | Specialization → course → module hierarchy, continue-where-you-left-off, credential framing, closed catalogue |
| `https://www.edx.org/` | Course/XSeries/degree hierarchy, global learner community framing |
| `https://oercommons.org/` | Resources → Collections → Hubs/Groups, CC licensing, "Build. Save. Collaborate.", public/private collaboration |
| This repo's `PRODUCT.md`, `RESEARCH.md`, `BACKEND_PLAN.md` | Madini's locked principles and existing capability baseline |
