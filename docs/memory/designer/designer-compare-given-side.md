---
name: designer-compare-given-side
description: Compare's given side (#15373): a side that is a tree handed to _sdCompareOpen, its name, second line and widgets, the pair's foot sentence and one action button, no choosers
---

## What is a given side?
- A side of the Compare window that is a tree handed to it, not stored anywhere: an Assistant proposal's After (`designer-proposal-compare.md`). Added by #15373 so a proposal can be seen before Apply. `left` / `right` as `{ tree, name, detail, widgets }` instead of `now` / `live` / `rev:<no>`.
- `PgCompareLook.given()` reads it (kind `given`); `side()` gives it for an object with `tree`. A missing or non-object tree is a side with no picture; `name` and `detail` become texts, `widgets` an array.
- Its name is the caption and the side's head; `detail` is the second line. "Drawing …", "… is drawn next" and "… could not be drawn." use the name.

## How is its picture drawn?
- As every side: `designer/compare_render`, the reader and the frames are unchanged. The request carries the side's own `widgets` (the draft side sends the editor's, every other stored side none).
- Pictures are kept per side for a given one (`pictureKey()`: `given:before` / `given:after`), as two given sides share no chooser value.

## What does such a pair leave out?
- `hasGiven(sides)`: no side choosers and no "Load this revision", even with `history`; `loadSide()` answers `''`.
- The title is `opts.title`, else "Compare", with the page's name after it.
- `new` (the left tree missing) reads "There is no other version to compare it with."

## What is its foot?
- `opts.foot.text`: a string, or a function of the reader's state and count; empty keeps the window's own sentence.
- `opts.foot.action` `{ label, run, off }`: one accent button beside Close. `off` true or a text turns it off; a text is its title, the reason. A click closes the window, then runs `run()`. No label or no `run`: no button (`footOf()`).
- `opts.note`: a text over the foot in every view, for what was left out of the proposal (`.sd-cmp-left-out`, #24425); empty draws nothing.
- Tests: `tests/designer_compare_look_test.php` (`test_compare_look_given_side`, `test_compare_look_given_foot`).
