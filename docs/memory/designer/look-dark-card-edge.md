---
name: look-dark-card-edge
description: The thin light edge of a card, list and menu on a dark page in the six looks without a card border (Pill, Layered, Display, Glass, Organic, Playful); why the light block is last
---

## How is a card without a border seen on a dark page?
- A dark card has the page's own background (#212529), and in six looks no border (`--pg-card-border-width: 0px`): only its shadow told it apart, 1.02:1 (Pill) to 1.07:1 (Glass) against the page. The weakest of them in light mode is 1.12:1.
- Playful's shadow takes the palette's primary: under 1.12:1 with 32 of the 34 palettes (Ink & Sand 1.01), over it with Amber (1.14) and Silver (1.29).
- Each of the six look files (`assets/css/themes/looks/`) has a `[data-bs-theme=dark]` block that puts `inset 0 0 0 1px var(--bs-border-color-translucent)` in front of `--pg-card-shadow`, `--pg-card-shadow-hover` and `--pg-menu-shadow`: 1.60:1, no size changed, light mode as before.

## Why is a list different?
- `.list-group-item` paints its own background over an inner ring of the list. Pill and Layered, whose list lines are transparent, draw the ring around the list (`0 0 0 1px`, no `inset`): 1.55:1, no layout space.
- Display (1.18:1), Glass and Organic (1.27:1) and Playful (1.60:1) lists have a line of their own that shows: no ring.

## Why does a light block stand last in the file?
- It gives a light section inside a dark page the look's own shadows.
- `pg_design_look_tokens()` reads the whole file and the last value wins. With the dark block last, a custom look or a design's variables made from the look would draw the ring in light mode.

## What does a custom look made from one of the six get?
- `pg_design_custom_look_css()` copies the base look's dark block, then its light block, behind its own (`_pg_design_look_mode_css()`), when neither "Lines" nor "Shadows" was changed in the builder.
- With either changed, no block is written: the person's choice stays as made, in dark mode too, even when it equals the base look's own value.
- "Lines" set to Thin or Thick also gives a colour to a card line (`var(--bs-border-color-translucent)`), hovered card and menu line (the card's) that is `transparent` in the base look (all three in Pill and Layered; the menu alone in Display, Glass, Organic, Playful and Luxe): only the width was written, and no line was drawn (#17621).
- A custom look saved before these has no edge on a dark page until it is saved again.

## What was left as it is?
- A design whose variables choose a shadow keeps that shadow, without the ring.
- Modal, offcanvas, toast and popover read `--pg-shadow` or `--pg-shadow-lg`: no ring.

## What guards it?
- `tests/dark_card_edge_test.php`: the ring of each look, the light block holding the look's own shadows and standing last, and every look with a card border of 0 having the ring or being on the test's measured list (empty today); a custom look's blocks with nothing, with every other control, and with a line or a shadow changed; the colour of a chosen line in every look.

Related: docs/memory/designer/design-theme-dark-lines.md, docs/memory/designer/design-theme-dark-filled-parts.md, docs/memory/designer/design-theme-look-and-palette.md
