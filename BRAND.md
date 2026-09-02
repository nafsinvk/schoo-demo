# Schoo — brand and UI guidelines

## The mark

Two interlocking rings: the "oo" that gives the name its shape, and the two sides a school
system joins — home and classroom, parent and teacher.

| File | Use |
|---|---|
| `assets/brand/mark.svg` | Blue tile, white rings. **Light backgrounds** — sign-in card, desktop rail, favicon |
| `assets/brand/mark-inverse.svg` | White tile, blue rings. **Dark backgrounds** — the navy top bar |
| `assets/brand/logo.svg` | Mark plus wordmark. The wordmark uses `currentColor`, so one file serves a dark rail and a white card |
| `public/uploads/logo.png` | Raster export, for PDFs — dompdf does not render SVG reliably |

Drawn as strokes rather than filled shapes so the counters stay open when it is scaled
down; a filled version closes into a blob by about 20px. Flat, never a gradient: this identity allows two filled shapes per screen and the mark
should not be a third.

Two variants rather than one filter. Never apply a knockout (`brightness(0) invert(1)`) —
it flattens the rings into a solid square. Pick the variant that suits the ground.

## Colour

**`css/tokens.css` is the only stylesheet in this repository that contains a hex value.**
Every other stylesheet and every view reads from it. If you need a colour that is not
there, add it to `tokens.css` — do not type a hex value anywhere else.

The exceptions, which cannot read a CSS variable and so must be kept in step by hand: the
four `manifest*.json` files, the `<meta name="theme-color">` tags, and the HTML e-mail and
PDF templates in `app/Services` and `app/Views/components`.

| Group | Purpose |
|---|---|
| `--brand-50 … --brand-900` | One hue at ten stops. `600` is the accent, `900` the ink used for chrome and primary buttons |
| `--n-0 … --n-900` | Neutrals, biased toward the brand hue rather than pure grey |
| `--present` `--late` `--absent` | The product's vocabulary, each with `-tint`, `-border` and `-text` |
| `--ok` `--warn` `--danger` | Generic status roles, aliased onto the three above |
| `--bg` `--surface` `--text` `--border` `--accent` | What components actually reference |

Status colour and the primary action are deliberately different *shapes*, not different
hues: the action is ink, the states are the attendance colours. See **Colour in practice**
below for the three-stop rule, which is the part that is easy to get wrong.

### The Bootstrap bridge

Bootstrap 5 loads from a CDN and cannot be recompiled, so the last section of `tokens.css`
points its `--bs-*` variables at the tokens.

Load order matters and is fixed in the three layouts:

```
bootstrap  →  tokens.css  →  style.css  →  ui.css
```

**Bootstrap first.** Both it and `tokens.css` declare `--bs-*` on `:root`, so whichever
loads last wins. The layouts used to load `tokens.css` first, which meant the entire bridge
was silently overridden by Bootstrap's stock values — invisible for as long as the brand
was also a blue, and immediately obvious the moment it was not.

`ui.css` last, so shared component rules beat both Bootstrap and `style.css`.

Two things the bridge has to do that are easy to miss:

- **Disabled states need their own overrides.** Every Bootstrap button variant carries its
  own `--bs-btn-disabled-bg`, and `.btn:disabled` outranks `.btn-primary`, so a disabled
  button ignores the variant overrides entirely.
- **Where `style.css` sets a property outright, the bridge must set the property too**, not
  just the `--bs-*` variable — otherwise the override does nothing.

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

Paper and hairlines, not cards and shadows.

Structure comes from dividers and whitespace. The only filled shapes on a screen are the
one primary action and the attendance states; everything else is type on paper separated
by a 1px rule. This is what makes a register of thirty students readable — thirty cards
is thirty borders the eye has to climb over.

## Typeface

**Archivo**, self-hosted, with its width axis (`wdth 62..125`).

Self-hosted deliberately. It was loaded by `@import` from Google Fonts and never actually
arrived: an `@import` inside a stylesheet is fetched only after that stylesheet parses,
and the woff2 was blocked outright — five of six faces stayed `unloaded` and the product
rendered in Helvetica while reporting "Archivo" as its computed family. `document.fonts`
reporting a family name is not evidence the face loaded; measuring a string at two widths
is. The files are in `public/fonts`, declared with `@font-face` in `tokens.css`, and
preloaded from each app's HTML.

The width is the point. This product is mostly names, batch titles and money in narrow
columns, and being able to *condense* a heading rather than shrink it keeps a long batch
name on one line at full size.

The convention is optical: **the larger the type, the narrower it is set.** A 32px date
and a 12px label then read as the same typeface rather than one being a blown-up copy of
the other.

| Token | Width | Used for |
|---|---|---|
| `--stretch-display` | 92% | the anchor figure, tallies, big dates |
| `--stretch-heading` | 96% | page titles (`h1`) |
| `--stretch-title` | 98% | section titles (`h2`), the wordmark |
| `--stretch-normal` | 100% | body, rows, labels |
| `--stretch-wide` | 112% | uppercase micro-labels, the mark |

`font-synthesis-weight: none` is set globally. Without it the browser fakes the axis by
scaling glyphs, which looks like a stretched font rather than a designed one.

### Figures are the content

Money, percentages and tallies are what people open the app to read. They are set
condensed, tight and tabular (`--figure-weight`, `--figure-tracking`, `--figure-stretch`)
so columns align and a total carries weight without shouting.

## Colour in practice

Fourteen colours, listed in section 1 of `tokens.css`. Nothing outside them appears
anywhere in the product.

Blue carries the brand **and** the "present" state, so a fully-attended register is
entirely blue and an exception is the only thing on screen wearing another colour. Amber
and red appear only for genuine exceptions — a late mark, an absence, an overdue fee, a
register not yet taken.

**Attendance is the vocabulary.** `--present` / `--late` / `--absent` are named for what
they are, and the generic `--ok` / `--warn` / `--danger` roles alias onto them. A product
with one vocabulary should not have a second one for the same three ideas.

**Every state colour has three stops, and they are not interchangeable:**

| Stop | For | Example |
|---|---|---|
| `--late` | a filled shape — a bar, a marked button | the Late pill when pressed |
| `--late-tint` | the ground of a chip or band | a warning banner |
| `--late-text` | **words on that tint** | the text inside that banner |

Setting `--amber-600` as words on `--amber-100` gives 3.36:1, below the 4.5 floor this
product holds itself to. So a warning band takes navy text with an amber dot: the state
still reads, and the sentence stays legible. `--red-600` on `--red-100` is 4.82:1 and
needs no such treatment.

**Navy, not blue, is the primary action.** The accent is also a *state* colour here —
present, active, a link. A blue Save button beside a blue Present segment makes the two
read as the same kind of thing, so the filled action button is `--navy-900`.

`--text-subtle` is 2.4:1 and is decorative only. Never put anything readable in it.

## Elevation

Almost nothing lifts. `--shadow-lg` is reserved for the two elements that genuinely float
above the page: the sticky action bar and the toast. Cards use a hairline border and no
shadow at all.

## Layout

- Content sits on white; `--canvas` is the ground the app sits on and the fill inside
  discs, search fields and tints.
- Rows over cards for any list of people.
- Radius varies by role: 16px cards, 10px inputs and buttons, 999px pills and discs.
- Exactly one shadow in the product, on the fixed bottom action bar.
- Sentence case everywhere. No ALL-CAPS labels — `sentenceCase()` in `lib/format.ts`
  handles the class names the database stores shouting.
- Dates are DD/MM/YYYY, the week runs Sunday to Thursday, currency is written BD.
- One primary action per screen, full width, filled.
- Secondary actions are rows with their current value on the right, or outlined buttons.
- The action bar is sticky, because a register is longer than a screen.
- Past 1100px a summary rail uses the spare column. It is summary only — every figure is
  summed from the same payload the cards render, so the two can never disagree. It does
  not exist below 1100px, where it would only push the list off the screen.

## Identity placement

`mark.svg` is forest on light — the sign-in card, the desktop rail.
`mark-inverse.svg` is light on forest — the dark top bar, where a forest tile on ink would
be two dark shapes with nothing between them.

Keep both in step when re-skinning; they are the same drawing inverted.

## Motion

`--motion-fast` (120ms) for state changes, `--motion-base` (200ms) for anything that
moves. Everything is disabled under `prefers-reduced-motion`.

Motion tokens live under `--motion-*`, not `--t-*`. They used to share the prefix with the
type scale, and `--t-base` was declared as a size and then again as a duration — so every
`font-size: var(--t-base)` in the product silently resolved to a duration and was dropped.

## Re-skinning for a client

1. Change the fourteen palette entries at the top of `css/tokens.css`. Check every text
   colour against white AND against `--canvas`, which is the disc and search-field
   ground and the tightest pairing in the product.
2. Swap `assets/brand/mark.svg` and `mark-inverse.svg`.
3. Regenerate `assets/icons/*` from the mark
   (`magick -background none -density 1200 mark.svg -resize NxN out.png`).
4. Update `theme_color` in the four `manifest*.json` and the `<meta name="theme-color">`
   in `frontend/index.html` and `frontend/teacher.html`. A manifest cannot read a CSS
   variable, so these are the only places the brand colour is repeated.
5. Change `APP_NAME` / `APP_INSTITUTION` in `.env`.

Nothing else should need touching. If you find yourself editing a hex value in any other
file, the token you need is missing and belongs in `tokens.css`.
