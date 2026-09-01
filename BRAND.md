# Schoo — brand and UI guidelines

## The mark

Two interlocking rings: the "oo" that gives the name its shape, and the two sides a school
system joins — home and classroom, parent and teacher.

| File | Use |
|---|---|
| `assets/brand/mark.svg` | The mark alone. Sidebar, app bar, favicon, anywhere under ~40px |
| `assets/brand/logo.svg` | Mark plus wordmark. The wordmark uses `currentColor`, so one file serves both the navy sidebar and a white login card |
| `public/uploads/logo.png` | Raster export, for PDFs — dompdf does not render SVG gradients reliably |

Drawn as strokes rather than filled shapes so the counters stay open when it is scaled
down; a filled version closes into a blob by about 20px. Never apply a knockout filter
(`brightness(0) invert(1)`) — the mark is already white-on-blue and reads on dark. That
filter belonged to the previous green wordmark and turns this one into a white square.

## Colour

**`css/tokens.css` is the only file in this repository that contains a hex value.** Every
other stylesheet and every view reads from it. If you need a colour that is not there, add
it to `tokens.css` — do not type a hex value anywhere else.

Rebranding the entire product — all three portals, e-mails, receipts, PDFs — means editing
the brand ramp at the top of that file and nothing else.

| Group | Purpose |
|---|---|
| `--brand-50 … --brand-900` | One hue, nine stops. `600` is the action colour, `900` the chrome |
| `--n-0 … --n-900` | Neutrals, cooled toward the brand hue rather than pure grey |
| `--ok` `--warn` `--danger` `--info` | Status only, each with a `-surface` and `-border` |
| `--bg` `--surface` `--text` `--border` `--accent` | What components actually reference |

Semantic colour is kept deliberately separate from brand so a status never competes with an
action. Green means *success*, not *primary button*.

### The Bootstrap bridge

Bootstrap 5 loads from a CDN and cannot be recompiled, so section 6 of `tokens.css` points
its variables at the tokens. Without it every `.btn-primary` and `.badge` keeps Bootstrap's
default blue and the page wears two palettes at once.

Load order matters and is fixed in the layouts:

```
tokens.css  →  bootstrap  →  module CSS  →  ui.css
```

`tokens.css` first so the bridge is in place before Bootstrap is read; `ui.css` last so the
shared component rules win.

## Shape, depth, spacing

One scale each, in `tokens.css`: `--r-*` for radii, `--shadow-*` for elevation, `--sp-*` for
spacing. Components that invent their own stop looking like a set — that is most of what
"modular" means in practice.

Shadows are tinted with the brand hue rather than neutral black, which reads muddy over a
cool surface.

## Components

`css/ui.css` holds the shared furniture for all three portals — surfaces, tables, buttons,
forms, chips, sidebar, modals. Per-module layout stays in that module's own stylesheet.

Conventions worth keeping:

- **Tabular numerals** wherever digits line up. A fee column in a proportional face reads as
  noise.
- **One focus treatment**, `--focus-ring`, on everything focusable. Bootstrap removes several
  default outlines and keyboard users should never have to guess where they are.
- **Wide tables scroll inside their own container.** The page body never scrolls sideways.
- **Status as chip, not just colour.** `.badge` uses a tinted surface with matching text, so
  it survives being printed in greyscale.

## Print

`tokens.css` redefines the palette under `@media print`: white ground, black text, no
shadows. A navy sidebar on paper helps nobody and costs a cartridge.

---

# Visual identity

The mark and the palette are above. This is how they are *used* — the decisions that make
three portals look like one product rather than three projects.

## Typeface

**Plus Jakarta Sans**, one family, weights 400–800.

Chosen over Inter deliberately. Inter is the default every admin tool already wears; Jakarta
is geometric enough to feel designed and humanist enough to stay legible at 13px in a fee
table, which is where this product actually lives. It is loaded once from `tokens.css`, so
swapping it for a client's face is a single line.

| Role | Size token | Weight | Notes |
|---|---|---|---|
| Page title | `--t-xl` | 700 | `-0.024em` tracking |
| Card title | `--t-base` | 700 | |
| Body | `--t-base` | 400–500 | |
| Secondary | `--t-sm` | 400 | `--text-muted` |
| Caption | `--t-xs` | 400 | `--text-subtle` |
| Label | `--t-xs` | 700 | uppercase, `.09em` |
| **Figure** | `--t-2xl`/`--t-3xl` | **800** | tabular, `-0.035em` |

Sizes outside `--t-*` are how a product stops looking like a set.

### Figures are the content

Money, percentages and counts are what people open this app to read, so they get their own
treatment: heaviest weight, tightest tracking, tabular numerals. Tabular matters — a fee
column in proportional figures does not line up, and a total that does not line up reads
as a list rather than a sum.

## Colour in practice

The ramp is in `tokens.css`. Two rules govern its use:

**Semantic colour is status, never decoration.** Green means *success*, not *primary
button*. The accent carries actions; `--ok` / `--warn` / `--danger` carry state. When the
two mix, a green Save button and a green "paid" chip teach the reader that colour means
nothing.

**A saturated colour is for a small chip, not a large area.** Anything bigger than a chip
uses the `-fill` variant. This is not fussiness: painted in chip-red, a 40% absence bar
read as an emergency rather than as attendance. Same data, different alarm.

| | Small (chips, text) | Large (bars, fills) |
|---|---|---|
| Good | `--ok` | `--ok-fill` |
| Warning | `--warn` | `--warn-fill` |
| Bad | `--danger` | `--danger-fill` |

## Elevation

Four steps, `--shadow-xs` to `--shadow-lg`, plus `--shadow-brand` for the single element
per screen that should lift off the page — usually the figure someone came to see.

Shadows are tinted with the brand hue rather than black, which over a cool surface reads as
light rather than dirt.

**Only interactive cards lift on hover.** A card that moves under the cursor and does
nothing when clicked is a promise the interface does not keep.

## Layout

- **One markup, two shapes.** Bottom tab bar under 900px, sidebar rail above it, moved
  entirely by CSS. No duplicated navigation to drift apart.
- **Content stops at 1120px.** A fee row stretched across 1600px is unreadable; the eye
  loses the line between name and amount.
- **Safe-area insets** are respected, so the tab bar clears the home indicator.
- **Wide content scrolls in its own container.** The page body never scrolls sideways.

## Identity placement

The lockup appears **once per screen**: in the rail on desktop, in the top bar on a phone.
Two lockups on one screen is a wordmark competing with itself.

## Motion

`--t-fast` (120ms) for state, `--t-base` (200ms) for movement, one easing curve. Everything
is disabled under `prefers-reduced-motion`.

## Re-skinning for a client

1. Replace the brand ramp in `tokens.css` — nine stops, one hue.
2. Replace `--font` and its `@import`.
3. Replace `assets/brand/mark.svg` and re-run the icon export.
4. Set `APP_NAME` and `APP_INSTITUTION` in `.env`.

Nothing else should need touching. If a colour resists changing, something has a hex value
where it should have a token — that is a bug, not a customisation.
