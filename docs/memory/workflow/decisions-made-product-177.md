---
name: decisions-made-product-177
description: Decisions made, product part 177 (2026-12-06): one theme picker with ready themes for the installer, the New design window and the designer, as drawn; what the architect settled around it
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-176.md`.

## How are a design's look and colour palette chosen? (owner, 2026-12-06, agent channel poll 57, message 816)
- Owner (2026-12-06, agent channel message 805): "tema seçiciler modernlessin hem install da hem tasarımcıda anlamak çok güç".
- What stood: the same two choices in three places drawn three ways. The installer's Design step: 18 look names as chips and 35 palette dots without names. The New design window's Template tab: the same, above the templates. The designer's Settings › Theme: 17 cards that look alike and 2,258 px of scrolling, in a window that covers the page.
- Asked with the drawing `designer/theme-picker-drawing.md` and three ways. Owner: "Çizildiği gibi".
- Not chosen: "Seçici böyle, tasarımcıda pencerede kalsın" (the same picker, kept inside Settings › Theme, no drawer); "Yalnız kartlar düzelsin" (no ready themes; only larger look cards in families and palettes with their names and four colours).
- Decided: one picker in the three places. Ready themes come first: a theme is a look and a palette worn together by one click, the template's own pairs leading. Each card is a small page drawn with the real values of its look and palette, seen light and dark by a switch.
- Under it "Choose the look and the colours one by one": the looks in four families, the palettes with their names and four colours in five tones with a search box.
- In the designer the picker is a drawer at the right, not the Settings window: the canvas stays in sight and is redrawn at each click.
- Unchanged: the 17 looks, the 34 palettes, the values written (`style.style_look`, `style.style_palette`), the template's suggestions, a look or a palette of one's own. No schema change.

## What did the architect settle around it? (architect, 2026-12-06, agent channel message 816)
- One script draws the picker in all three places from one catalogue; no PHP twin of it. The installer keeps its two posted fields, so a post without the script still carries the template's own pair.
- Which look is in which family, which palette in which tone, and the twelve ready pairs: `designer/theme-picker-data.md`, the architect's to change.
- The light and dark switch redraws the cards only; it never writes the design's colour mode.
- Built by plan theme-picker (TP1-TP7, closed 2026-12-06); what was built: `designer/theme-picker.md`.
