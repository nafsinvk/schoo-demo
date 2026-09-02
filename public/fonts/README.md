# Archivo

Self-hosted rather than loaded from Google Fonts. The `@import` version never actually
arrived — an `@import` inside a stylesheet is only fetched after that stylesheet parses,
and the woff2 was blocked, so the product silently rendered in Helvetica. See the note in
`css/tokens.css`.

- `archivo-latin.woff2` — latin subset, variable: weight 400–700, width 62–125
- `archivo-latin-ext.woff2` — latin-extended subset, same axes

Both are the variable font, which is what the width axis in this design depends on.

Licensed under the SIL Open Font License 1.1 — see `OFL.txt`. The licence must stay with
these files if they are copied elsewhere.

To update: fetch the current CSS from
`https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..700`
with a modern browser User-Agent (Google serves woff2 only to browsers that support it),
then download the URLs it names and replace the files above.
