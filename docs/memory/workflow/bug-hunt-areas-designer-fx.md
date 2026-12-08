---
name: bug-hunt-areas-designer-fx
description: The bug hunt in the visual editor's Interactions (designer_fx.php, pg_fx.src.js, 2026-12-08): what it fixed, what read clean, what was left
module: designer_fx
---

## Which area was hunted?
- `includes/fn/designer_fx.php`, `assets/js/pg_fx.src.js` and `tests/designer_fx_test.php`: one `_fx` effect per node, its `data-pg-fx-*` attributes and how the page plays them.

## What did the hunt fix? (PR #14521)
- After an entrance played, or a hover or click effect went back, the effect's transition (with its delay) stayed inline on the node, over the stylesheet's: a button lost its colour transition, and an Options Transition or Hover Transform waited for the entrance's delay. `settle()` in `pg_fx.src.js` gives the node its own back once the move is over (`designer-interactions-script.md`).
- A Colour chapter kept the colours read when the page loaded: after the theme switcher (or the system) changed light and dark, it painted the page in the other mode's colours. They are read again on the switch (`designer-interactions-chapter.md`).
- Tests: `test_designer_fx_script_gives_the_transition_back`, the theme steps of `test_designer_fx_script_chapters`.

## What read clean?
- `pg_fx_normalize()`, `pg_fx_attrs()` and `pg_fx_easing_clean()`: every value is from a fixed list, an integer or a curve rebuilt from its numbers, so nothing typed reaches the attributes unescaped; `pg_fx_inject()` adds the style and script once, also on the second block-script run.
- The script's reading of the attributes matches the normalizer; reduced motion at load and turned on while open (entrances shown, scroll effects and scenes put back, counts finished, videos paused); the count's number formats; the video's pause button and a refused `play()`.

## What was left?
- #14524: a designed pop-up's interactions are never bound (`frontend.src.js` copies the template after load and does not call `pgFxBind()`): entrances stay hidden 3 s, an autoplay video stays still.
- While a hover or click effect holds, the node's transition is the effect's only, so a colour change of the node's Hover state is not eased during it; composing the two needs the computed transition list, left as small.
- Scroll effects, parallax and scenes bound while reduced motion was on do not start when it is turned off; a reload plays them.
