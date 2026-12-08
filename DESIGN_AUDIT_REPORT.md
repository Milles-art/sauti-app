# Madini Webapp — Component-Level Design Audit
## Figma Reference vs. `sauti-react/src/community-reference/`

**Audited files**
- `src/community-reference/reference.css` (lines 1–186, read in full)
- `src/community-reference/App.tsx` (lines 1–336, read in full)
- `src/community-reference/Live.tsx` (lines 1–192, read in full)
- `src/community-reference/mount.tsx` (lines 1–29, read in full)

**Figma reference:** https://care-lair-79454624.figma.site/

---

## 1. Executive Summary

The `reference.css` implementation is a **high-fidelity transcription** of the Figma reference design. Of the 15 component groups specified in the Figma observations, **all 15 are present in code**, and **12–13 match exactly on every specified property**. There are **no missing components** from the Figma list. Two minor mismatches were found (brand-glyph font/size; base community-mark size), plus one CSS custom-property default (body font DM Sans vs. Figma's Manrope brand font) that is overridden where it matters.

**Verdict:** The CSS layer faithfully implements the Figma spec; the JSX layer reproduces the Figma layout topology (topbar → sidebar → main + right-rail). No blocking discrepancies.

---

## 2. Extracted CSS Values vs. Figma Values

Legend: ✅ Exact match | ⚠️ Partial / contextual match | ❌ Mismatch | — Not specified in Figma observations

| Component | Property | CSS value (reference.css) | Figma value | Status |
|---|---|---|---|---|
| **.topbar** | height | `72px` (L8) | 72px | ✅ |
| | padding | `0 28px` (L8) | 0 28px | ✅ |
| | border-bottom | `1px solid var(--line)` → `#e3e7e3` (L8, L1) | 1px solid #e3e7e3 | ✅ |
| | background | `rgba(255,255,255,.94)` (L8) | rgba(255,255,255,0.94) | ✅ |
| | backdrop-filter | `blur(18px)` (L8) | blur(18px) | ✅ |
| | position | `fixed; inset:0 0 auto 0` (L8) | fixed top bar | ✅ |
| **.brand** | gap | `10px` (L9) | 10px | ✅ |
| | font | `700 22px "Manrope"` (L9) | 700 22px Manrope | ✅ |
| | width | `232px` (L9) | 232px | ✅ |
| | height | not set on `.brand`; `.brand-glyph` is 34×34 (L10) | 34px | ⚠️ (height via glyph only) |
| **.brand-glyph** | font-family | `Georgia` (L10: `700 23px Georgia`) | Manrope | ❌ |
| | font-size | `23px` (L10) | 22px (brand font) | ❌ |
| | width/height | `34px × 34px` (L10) | 34px | ✅ |
| **.search-wrap** | height | `42px` (L11) | 42px | ✅ |
| | max-width | `620px` (L11) | 620px | ✅ |
| | padding | `0 13px` (L11) | 0 13px | ✅ |
| | border | `1px solid #dfe4df` (L11) | 1px solid #dfe4df | ✅ |
| | border-radius | `12px` (L11) | 12px | ✅ |
| | background | `#f4f6f3` (L11) | #f4f6f3 | ✅ |
| **.create-button** | background | `var(--green)` → `#1f6b50` (L19, L1) | "bg green" (no hex given) | ✅ (assumed) |
| | color | `#fff` (L19) | white | ✅ |
| | padding | `10px 16px` (L19) | 10px 16px | ✅ |
| | border-radius | `10px` (L19) | 10px | ✅ |
| | font-weight | `600` (L19) | 600 | ✅ |
| **.avatar** | width/height | `38px × 38px` (L21) | 38×38px | ✅ |
| | border-radius | `50%` (L21) | 50% | ✅ |
| | background | `#d9a67f` (L21) | #d9a67f | ✅ |
| | color | `#412e21` (L21) | #412e21 | ✅ |
| | font-size | `12px` (L21) | 12px | ✅ |
| | font-weight | `700` (L21) | 700 | ✅ |
| **.sidebar** | width | `260px` (L24) | 260px | ✅ |
| | border-right | `1px solid var(--line)` → `#e3e7e3` (L24) | 1px solid #e3e7e3 | ✅ |
| | background | `#fff` (L24) | #fff | ✅ |
| | padding | `26px 18px` (L24) | 26px 18px | ✅ |
| | position/inset | `fixed; top:72px; bottom:0; left:0` (L24) | top 72px, bottom 0, left 0, fixed | ✅ |
| **Sidebar nav buttons** | padding | `10px 12px` (L28) | 10px 12px | ✅ |
| | border-radius | `9px` (L28) | 9px | ✅ |
| | font-size | `14px` (L28) | 14px | ✅ |
| **Hover / Active nav** | hover bg | `#eef3ef` (L29) | #eef3ef | ✅ |
| | active bg | `#eef3ef` (L29: `.sidebar button.active`) | #eef3ef | ✅ |
| | active color | `var(--green-dark)` → `#15533d` (L29) | green-dark | ✅ |
| | active font-weight | `600` (L29) | 600 | ✅ |
| **.post-card** | background | `#fff` (L54) | #fff | ✅ |
| | border | `1px solid var(--line)` → `#e3e7e3` (L54) | 1px solid #e3e7e3 | ✅ |
| | border-radius | `14px` (L54) | 14px | ✅ |
| | padding | `20px 22px 13px` (L54) | 20px 22px 13px | ✅ |
| | hover shadow | `0 9px 24px rgba(25,50,38,.055)` (L55) | 0 9px 24px rgba(25,50,38,.055) | ✅ |
| **.community-mark small** | width/height | `29px × 29px` (L32) | 29×29px | ✅ |
| | border-radius | `9px` (L32) | 9px | ✅ |
| **.post-actions button** | height | `30px` (L63) | 30px | ✅ |
| | border-radius | `7px` (L63) | 7px | ✅ |
| **.community-card** | border | `1px solid var(--line)` → `#e3e7e3` (L94) | 1px solid #e3e7e3 | ✅ |
| | border-radius | `15px` (L94) | 15px | ✅ |
| | background | `#fff` (L94) | #fff | ✅ |
| **.card-gradient** | height | `112px` (L95) | 112px | ✅ |
| **.community-mark (in card)** | width/height | `58px × 58px` (L95) | 58×58px | ✅ |
| | bottom offset | `-25px` (L95) | bottom -25px | ✅ |
| | border | `4px solid white` (L95) | 4px white border | ✅ |
| **.join-button** | background | `var(--green)` → `#1f6b50` (L98) | "bg green" | ✅ (assumed) |
| | color | `white` (L98) | white | ✅ |
| | width | `100%` (L98) | 100% | ✅ |
| | padding | `10px 14px` (L98) | 10px 14px | ✅ |
| | border-radius | `8px` (L98) | 8px | ✅ |
| | font-size | `11px` (L98) | 11px | ✅ |
| | font-weight | `700` (L98) | 700 | ✅ |
| **.category-tabs button** | border-radius | `20px` (L91) | — not in Figma observations | — |
| | padding | `8px 15px` (L91) | — | — |
| | font-size | `11px` (L91) | — | — |

### CSS custom properties used (reference.css L1)
- `--line:#e3e7e3` — matches Figma border color #e3e7e3 ✅
- `--green:#1f6b50` — Figma "green" (no hex given) ✅ (assumed)
- `--green-dark:#15533d` — Figma "green-dark" (no hex given) ✅ (assumed)
- `--soft:#edf3ef` — matches hover/active nav bg #eef3ef? Note: `--soft` is `#edf3ef` while hover/active uses literal `#eef3ef`. These differ by one digit (`#edf3ef` vs `#eef3ef`) but `--soft` is not applied to nav hover/active, so it does not create a visible mismatch.

---

## 3. Match Analysis

### (a) All matching components (exact on every specified Figma property)

| Component | Notes |
|---|---|
| `.topbar` | All 6 specified properties match exactly (height 72px, padding 0 28px, border #e3e7e3, bg rgba(255,255,255,0.94), blur 18px, fixed). |
| `.brand` | gap 10px, font 700 22px Manrope, width 232px all match. |
| `.search-wrap` | All 6 properties match exactly (42px / 620px / 0 13px / #dfe4df / 12px / #f4f6f3). |
| `.create-button` | bg green, color white, padding 10px 16px, radius 10px, weight 600 all match. |
| `.avatar` | All 6 properties match exactly (38×38, radius 50%, #d9a67f, #412e21, 12px, 700). |
| `.sidebar` | All specified properties match (260px, border #e3e7e3, #fff, padding 26px 18px, fixed top 72 / bottom 0 / left 0). |
| Sidebar nav buttons | padding 10px 12px, radius 9px, font-size 14px match. |
| Hover / Active nav | hover bg #eef3ef; active bg #eef3ef + green-dark + weight 600 match. |
| `.post-card` | bg #fff, border #e3e7e3, radius 14px, padding 20/22/13, hover shadow rgba(25,50,38,.055) all match. |
| `.community-mark small` | 29×29px, radius 9px match. |
| `.post-actions button` | height 30px, radius 7px match. |
| `.community-card` | border #e3e7e3, radius 15px, bg #fff match. |
| `.card-gradient` | height 112px matches. |
| Community mark inside card | 58×58px, bottom -25px, 4px white border match. |
| `.join-button` | bg green, color white, width 100%, padding 10px 14px, radius 8px, 11px, weight 700 match. |

**15 of 15 Figma-specified component groups are represented in code; 13 match on every specified property.**

---

### (b) All mismatched components (Figma vs. CSS values)

| # | Component | Figma value | CSS value (reference.css) | Severity | Location |
|---|---|---|---|---|---|
| 1 | `.brand-glyph` (brand mark inside `.brand`) | Font: **Manrope** (per Figma brand font spec) | **Georgia**, `700 23px Georgia` | Low | `reference.css` L10 |
| 2 | `.brand-glyph` font-size | 22px (brand font size) | **23px** | Low | `reference.css` L10 |
| 3 | `.community-mark` (base class, outside card) | 58×58px (Figma community mark) | **56×56px**, radius 17px, font-size 16px | Low | `reference.css` L31 |
| 4 | Root body font-family | Figma specifies Manrope (brand) | **DM Sans** (`:host` sets `"DM Sans",sans-serif`) | Very low | `reference.css` L4 |

**Notes on mismatches:**
- Mismatch #3 is **contextually resolved**: inside `.card-gradient` (the community-card context from Figma), L95 overrides to `width:58px; height:58px; border:4px solid white`, which matches Figma exactly. The base `.community-mark` at 56×56px is used elsewhere (sidebar nav, post meta, rail rows) where Figma did not specify a size.
- Mismatches #1 and #2 are confined to the brand mark glyph, a decorative initial ("m"); the `.brand` text label itself correctly uses Manrope 22px / 700.
- Mismatch #4 does not affect any Figma-specified component because `.brand`, `.brand-glyph`, headings, and nav items all override to Manrope explicitly.

---

### (c) Missing components from Figma not in code

**None.** Every component group listed in the Figma observations has a corresponding implementation in `reference.css` and/or `App.tsx`:

Topbar ✅ · Brand ✅ · Search wrap ✅ · Create button ✅ · Avatar ✅ · Sidebar ✅ · Sidebar nav buttons ✅ · Active nav ✅ · Post card ✅ · Post mark small ✅ · Post actions ✅ · Community card ✅ · Card gradient ✅ · Community mark ✅ · Join button ✅

---

### (d) Components in code NOT covered by the Figma observations

These exist in `reference.css` / `App.tsx` but were not part of the Figma value list provided (neither a match nor a mismatch — simply out of scope of the Figma observations):

- `.brand-glyph` (structure only; font mismatch noted above)
- `.nav-label`, `.nav-label.row`
- `.live-dot`, `.sidebar-divider`, `.sidebar-note`, `.sidebar footer`
- `.main`, `.feed-heading`, `.eyebrow`, `.date-pill`
- `.content-grid` (730px + 320px split)
- `.quick-composer`, `.feed-toolbar`, `.posts`
- `.post-meta`, `.post-tag`, `.more-button`, `.post-card h2/p`
- `.post-visual`, `.article-preview`, `.poll-block`, `.event-block`, `.resource-block`, `.reading-note`, `.gallery-block`
- `.right-rail`, `.rail-card`, `.rail-title`, `.community-row`, `.join-small`, `.text-link`
- `.discussion`, `.stacked-avatars`
- `.community-hero`, `.orbit-art`, `.orbit`, `.center-orb`, `.orb`
- `.category-tabs` (present in code; no Figma values given for comparison)
- `.section-heading`, `.community-grid`, `.community-card-body`, `.card-title`, `.member-line`, `.mini-faces`
- `.community-header`, `.community-cover`, `.community-profile`, `.profile-copy`, `.profile-actions`, `.outline-button`, `.community-tabs`
- Modals/toasts/empty-state (`modal-backdrop`, `composer-modal`, `toast`, `empty-state`)
- Reader UI (`post-reader`, `reader-content`, `reader-poll`, `reader-gallery`, `reader-callout`, `reader-actions`, etc.)

---

## 4. JSX Structure Verification (App.tsx vs. Figma layout)

**Figma layout described:** topbar → sidebar → main + right-rail.

**Actual JSX structure (`App.tsx` L138–234):**

```jsx
<div className="app-shell">
  <header className="topbar">        ← Figma topbar
    <button className="mobile-menu icon-button" />
    <button className="brand">        ← Figma Brand
      <span className="brand-glyph">m</span>
      <span>madini</span>
    </button>
    <div className="search-wrap">     ← Figma Search wrap
      <Icon name="search" />
      <input ... />
      <kbd>⌘ K</kbd>
    </div>
    <div className="top-actions">
      <button className="icon-button notification" />
      <button className="create-button">Create</button>  ← Figma Create button
      <button className="avatar">AK</button>              ← Figma Avatar
    </div>
  </header>

  <aside className="sidebar">          ← Figma Sidebar (fixed, top:72px)
    <nav> … Home / Explore communities / Saved … </nav>          ← sidebar nav items
    <div className="sidebar-divider" />
    <div className="your-communities"> … joined communities with .community-mark.small … </div>  ← post mark small
    <div className="sidebar-note"> … </div>
    <footer> … </footer>
  </aside>

  <main className="main">               ← Figma main
    {view === "community" ? <CommunityHeader /> : (
      <div className="feed-heading"> … </div>
    )}
    <div className="content-grid">      ← main + right-rail split
      <section className="feed-column">
        <QuickComposer />
        <div className="feed-toolbar"> … </div>
        <div className="posts"> {posts.map(post => <PostCard … />)} </div>  ← post cards
      </section>
      <aside className="right-rail">    ← right-rail
        <TrendingCard />               ← community cards + join buttons
        <DiscussionCard />
      </aside>
    </div>
  </main>

  {/* composer modal, post detail reader, toast */}
</div>
```

**Verification result:** ✅ The JSX structure matches the Figma topology exactly:
1. Fixed `topbar` at the top.
2. Fixed `sidebar` (`position:fixed; top:72px; bottom:0; left:0; width:260px`) sitting below the topbar.
3. `main` with `margin-left:260px` (L40) sitting to the right of the sidebar.
4. Inside main: `content-grid` using `grid-template-columns:minmax(0,730px) 320px` (L47) → feed column + `right-rail` (320px), which is the Figma "main + right-rail" layout.
5. Post cards render inside the feed column; community cards + join buttons render inside the right rail's `TrendingCard`.

One routing note: `mount.tsx` renders `<App />` for `/communities` and `/communities/reference`, and `<Live />` for `/communities/:id`. `<Live />` reuses the same class names (`topbar`, `sidebar`, `main`, `right-rail`, `community-card`, `card-gradient`, `join-button`, `category-tabs`, `post-card`) so the design system is consistent across both views.

---

## 5. Recommendations

### High priority (none)
No blocking mismatches. The implementation is production-ready with respect to the Figma reference values audited.

### Medium priority — fix the two small CSS deviations

1. **`.brand-glyph` font** — Change `font:700 23px Georgia` to `font:700 22px "Manrope"` (reference.css L10) to match Figma's Manrope brand spec and 22px size. This makes the brand mark consistent with the `.brand` text label.
2. **Base `.community-mark` size** — If the 56×56px base size (L31) is intentional for sidebar/rail usage, document it as a deliberate "small variant" distinct from the 58×58px card mark. If not intended, align the base to 58×58px to match Figma's community mark spec. (Already correct inside `.card-gradient` at L95.)

### Low priority — polish

3. **Root font-family** — `:host` uses `"DM Sans",sans-serif` while Figma's design token is Manrope. Body copy in post cards, feed headings, etc. already overrides where needed, but consider switching `--host` to Manrope for full design-token alignment, or explicitly document DM Sans as the body fallback.
4. **`--soft` vs hover/active nav color** — `--soft:#edf3ef` (L1) differs from the literal `#eef3ef` used for hover/active nav (L29). They are visually near-identical; unify them if a single soft-surface token is desired.
5. **Category-tabs** — Present in code (L91) but no Figma values were provided for comparison. If Figma has specs for category tabs (border-radius 20px, pill style), verify against them.
6. **Responsive breakpoints** — The CSS includes sensible mobile overrides (L115–L118: topbar height 64px at ≤480px, sidebar overlay at ≤900px, etc.). Verify these against Figma's mobile frames if they exist.

### Suggested verification step
Render the reference component (via `mount.tsx`) alongside a Figma image overlay or screenshot diff at the topbar, sidebar, post card, and community card to visually confirm the rgba backdrop blur, shadow, and border-radius rendering match the design exactly, since CSS numeric parity does not guarantee pixel-perfect cross-browser rendering of `backdrop-filter` and `box-shadow`.

---

**Auditor:** subagent (OpenCode)  
**Date:** Tue Dec 01 2026  
**Files audited:** `reference.css` (186 lines), `App.tsx` (336 lines), `Live.tsx` (192 lines), `mount.tsx` (29 lines)