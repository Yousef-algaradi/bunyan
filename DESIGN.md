# BUNYAN Design System

## Direction

Modern architectural interface. Calm, precise and professional, with warm stone surfaces, deep green structure and restrained brass accents. The interface should feel like a well-drawn engineering sheet, not a generic AI landing page.

## Tokens

- Primary: #183D32
- Secondary: #C99B52
- Background: #F7F5EF
- Surface: #FFFFFF
- Border: #E8E5DC
- Text: #252A28
- Muted: #777D78
- Radius: 10px for controls, 14px for panels
- Spacing base: 4px, with common steps 8, 12, 16, 24, 32, 48 and 64px
- Motion ease-out: cubic-bezier(0.23, 1, 0.32, 1)
- Motion duration: 140ms for press feedback, 200ms for panels

## Typography

- IBM Plex Sans Arabic stored locally.
- Arabic RTL in every interface.
- Tabular numbers for quantities, prices and measurements.
- Clear hierarchy through size, weight and spacing before color.

## Composition rules

- Start inside the task on operational screens.
- Pair each answer with evidence and each control with the result it changes.
- Avoid nested cards, purple gradients, glow, glass decoration and equal-weight card trios.
- Use one dominant action per view.
- Keep borders quiet and shadows minimal.
- Design empty, loading, error, success, disabled and focus states.

## Motion rules

- Motion must explain feedback, state or spatial relationship.
- Frequent actions stay instant or near-imperceptible.
- Animate transform and opacity only.
- Respect reduced motion and gate hover motion to fine pointers.

## Design polish pass (after final release)

Applied the saved design skills together — UI/UX Pro Max (priority order: accessibility, touch, layout, typography/color, forms, charts), Anthropic Frontend Design (subject-grounded identity, anti-template critique, restraint), Taste, Impeccable (audit/harden) and Emil (motion). Identity tokens above are unchanged and outrank every catalog recommendation.

Audit findings fixed:
- Dashboard hero, blueprint card, roadmap list and system-check block had markup with no CSS; they are now styled (hero grid with a blueprint room diagram in the deep-green/brass identity).
- Muted text darkened to #5C645E and brass text variants added (#8A6420 on light, #E7C987 on green) for 4.5:1 contrast; visible brass focus ring on all interactive elements.
- Sidebar user email no longer clips (min-width:0 + truncation); active nav indicator on the correct RTL edge; nav targets at least 46px, buttons 44px, inputs 48px.
- Stat cards: auto-fit grid (no orphan row), brass edge, icon chips, tabular values. Tables: warm header band, zebra rows, numeric alignment, bordered scroll wrap. Status badges carry a dot, not color alone.
- Editor canvas gained a quiet dot grid; tool buttons keep 58px targets with clear active state; charts use rounded bars, point-style legends and muted gridlines from the same palette.
- Small screens: stage pill hidden, hero actions wrap two-up, chart height reduced; print stylesheet hides chrome and avoids panel breaks. Reduced-motion rules retained.

## Visual richness pass (owner visual references)

The owner supplied two reference images (a dark luxury coffee site and a
light deep-green drinks site) as visual nourishment. Principles taken,
adapted to BUNYAN identity — no design, brand, copy or imagery copied:

- Confident editorial headline scale on auth and dashboard hero.
- Layered depth behind the hero subject: arch backdrop, brass sun disc,
  dimension lines and a tilted framed floor-plan card on auth; radial warm
  light over deep green on the dashboard hero and project visuals.
- Warm light: brass-tinted radial washes over the stone background,
  warmer stat/project cards, brass primary action on dark surfaces.
- Product-style project cards: local SVG house drawing, status badge,
  meta chips (land/floors/building area), prominent budget number and a
  clear open action, replacing the projects table. Search/filter kept.
- Alternating light/dark rhythm: dark dashboard hero and sidebar against
  light working panels; small trust badges under hero actions and on auth.
- Generous breathing room and editorial page-head rule; empty states get
  an arched, dashed-ring icon.
- Restraint: editor, 3D and tables stay practical; motion remains
  transform/opacity, hover-gated, reduced-motion respected. All artwork
  is inline SVG/CSS stored in the project; no external images or fonts.

## Design-tools pass (Vercel guidelines + design systems + Image to Code)

Tools applied: `web_design_guidelines` (Vercel Web Interface Guidelines,
pinned snapshot `web-interface-guidelines@434b7f9`, read from the saved
local reference — nothing fetched), generic design-system principles only
from Awesome Design evaluation (spacing rhythm, hierarchy, tabular
figures, states — no brand identity, colors or layouts copied),
`image_to_code` (after2 screenshots vs a calm luxury architectural target),
`playwright_testing` (real browser, desktop + 390px mobile), with
Impeccable/Emil/Taste/UI-UX Pro Max principles from earlier passes kept.
Identity, offline rule and all functions/permissions/numbers unchanged.
Regression guard: `tests/DesignAuditTest.php`.

### Vercel audit — findings fixed

- Accessibility: no skip link → skip link to `#main-content` / `#auth-main`
  in both layouts; decorative Bootstrap icons exposed to AT → every
  `<i class="bi …">` now `aria-hidden="true"`; editor icon-only buttons
  (undo/redo/zoom/fit) had `title` only → `aria-label`; plan tools had no
  pressed state → `aria-pressed` synced in JS; project status badge sat
  inside an `aria-hidden` visual → badge readable again; documents delete
  modal had no label → `aria-labelledby` to its title; modal titles were
  `h5` after `h3` → `h2.fs-5`; editor page skipped `h2` → visually-hidden
  `h2`; canvas/3D/analytics charts → `role="img"` with labels; progress
  bars → `aria-label`; table headers → `scope="col"` (empty action header
  gets a visually-hidden name); 500-page alert → `role="alert"`;
  `translate="no"` on the BUNYAN wordmark.
- Forms: 133 labels in calculations/finance/materials/project-structure
  were not associated with their controls → label now wraps the control
  (one shared hit target, works inside loops without duplicate ids);
  number inputs had no `inputmode` → `decimal`/`numeric` by step (also in
  the editor property fields); phone fields were plain text → `type="tel"
  inputmode="tel" autocomplete="tel"`; email fields → `spellcheck="false"`;
  number/date/search → `autocomplete="off"`; placeholder contrast was
  2.59:1 → `#646C66` (5.41:1); server error summary now receives focus;
  POST submit buttons get a loading state (`aria-busy`, spinner, `…`,
  re-enabled after 6s for downloads). Field-level inline errors do not
  exist in the current server validation (summary only) — noted, not
  invented.
- Focus/touch/layout: touch targets below 44px (`.btn-sm` 38px,
  mobile menu 42px, anchor nav and inline-edit summaries 40px) → all
  ≥44px, checkboxes 20px; `touch-action:manipulation`, intentional
  `-webkit-tap-highlight-color`, `overscroll-behavior:contain` on
  modal/drawer/table wraps, safe-area insets on mobile chrome,
  `scroll-margin-top` under the sticky topbar, `theme-color` +
  `color-scheme:light` meta. Mobile drawer: `aria-controls`, scrim,
  close button, Escape closes, focus moves in on open and back on close,
  closed drawer is `visibility:hidden` (out of tab order).
- Motion/typography/content: reduced-motion already honored (spinner
  included), no `transition:all`, `text-wrap:balance` headings /
  `pretty` paragraphs, tabular numerals on all table cells and money.
- Contrast verified numerically: muted 5.60:1 on bg / 6.11:1 on white,
  brass text 5.35:1, brass-on-green 7.48:1, danger 6.05:1, success
  5.13:1, white-on-primary 11.98:1.
- Already passing before this pass: visible `:focus-visible` ring,
  `role="alert"`/`role="status"` live regions, destructive actions behind
  confirmation modals/`confirm()`, editor unsaved-changes `beforeunload`,
  semantic buttons/links, no paste blocking, no zoom disabling, local
  fonts with `font-display:swap`, no external assets (test-enforced).

### Mobile overflow bugs found by real-browser testing (390px)

Playwright (local install in workspace + Chrome Headless Shell) against a
throwaway local instance seeded by the acceptance scenario found pages
that rendered shifted/blank on mobile — static reading had missed them:

- Grid/flex children default `min-width:auto` let wide tables expand the
  page (dashboard) → `min-width:0` on grid children and panels.
- Later desktop `.sidebar{width:100%}` overrode the drawer width and
  `.app-shell{grid-template-columns:1fr}` used an auto minimum track →
  drawer `min(86vw,300px)`, shell `minmax(0,1fr)`.
- RTL table wraps leaked their internal scroll into the document scroll
  area (finance/materials shifted sideways, `innerWidth` 676/539 at a
  390px viewport) → `.table-wrap{contain:paint}`; tables now scroll
  inside their wrap only.

Verified in browser (24/24): login flow, no horizontal overflow on
desktop 1440px and mobile 390px across dashboard/projects/project/
editor/3D/calculations/analytics/finance/materials, drawer
open/scrim/focus/Escape/close, modal labelled + Escape, wrapped-label
focus, editor tool tap + `aria-pressed` on mobile, visible buttons
≥44px, zero console errors and zero failed/external requests.
Screenshots: `screenshots/after3/` in the delivery folder (8 desktop +
8 mobile).

### Design-system principles applied

4/8 spacing tokens (`--space-1…7`), one dominant action per view
(hero primary full-width on mobile, secondaries quieter), tabular
figures with end-aligned numeric columns, consistent
hover/active/disabled/loading states, quiet borders, status never by
color alone (dot + text, kept).

### Image to Code — after2 diffs vs calm architectural target

- Dashboard hero: seven equal-weight actions crowded two rows →
  secondaries quieter (translucent, thinner border), primary wider;
  blueprint tilt reduced to −1.2°; trust pills slightly muted.
- Projects: single card stretched in a void → card column capped at
  380px, visual height capped; search toolbar wraps full-width fields
  on mobile instead of squeezing.
- Editor: hint could clip on small screens → capped height with scroll;
  empty properties panel tightened; canvas min-height tuned for mobile.
- Auth/login and analytics already matched the target (layered scene,
  calm charts) — left as-is apart from audit fixes. No external imagery
  added; all artwork remains local inline SVG/CSS.

## Journey expansion pass

- Journey map: deep-green editorial hero with brass progress, eight stage
  cards with numbered/check discs, requirement checklists derived from real
  data, one dominant next-step action; completed stages stay revisitable.
- Plan suggestions: three option cards with local SVG room previews in the
  identity palette, room dimension tables, features/notes, single adopt action.
- Design customization: palette cards with swatches (apply-on-click, editable
  after), color inputs and style selects; saved design drives 3D and tour.
- Cinematic tour: dark green stage, caption card per scene, scene chips,
  play/pause/prev/next/restart/speed/fullscreen; GSAP (vendored locally,
  Standard No-Charge license) choreographs camera and layer reveals;
  reduced-motion honored. No MP4 claim.
- Editor element library: labeled ready-made rooms/furniture buttons (≥44px),
  duplicate/copy/paste/rotate/lock actions; save keeps scroll and selection.
- Assistant panel: warm brass-tinted card, accept/dismiss per suggestion.
