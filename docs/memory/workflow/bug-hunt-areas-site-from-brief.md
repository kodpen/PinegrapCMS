---
name: bug-hunt-areas-site-from-brief
description: Second hunt of code area site-from-brief (2026-12-08): the late plan answer on another start's footer line, the colour trimmed unlike the browser; what read clean
---

## What was the area?
- `site-from-brief` of `bug-hunt-areas-10.md`: `includes/fn/site_brief.php`, the "Describe it" pane (`pg_designer_describe_pane()`), the brief's parts of `assets/js/designer_describe.js` and `tests/site_brief_test.php`. The first hunt of 2026-11-29: `bug-hunt-site-from-brief.md`. The plan request and run (`site_plan.php`) belong to `designer-sketch` (`bug-hunt-areas-designer-sketch.md`).

## Which faults were fixed?
- "Plan my site", then a move to another start before the answer came: the answer wrote "Making these pages takes about…" (or the refusal) into the window's shared footer line, shown under Blank and over Figma's frame count; a "too many" left the line rose for the next start. `say()` now writes only while the foot is Describe it's and `show()` puts the words back (`designer/site-plan-screen.md`).
- The brand colour was trimmed with PHP's `trim()` on the server and `String.trim()` in the browser: a colour pasted with a no-break space or a byte order mark was taken by one and refused by the other. `pg_site_brief_trim()` takes the browser's spaces.
- Both in the PR "Bug hunt — site from a brief".

## What read clean?
- The twin check, fuzzed with 3,000 random briefs (spaces, Turkish and German letters, sigma, emoji, NUL): only the colour's trim differed.
- The chips' Turkish names (all 14 distinct), restore of a kept brief across a change of panel language, own pages named like Object's members, the kind's chips while no chip was pressed, the set-up card's line (administrators only, left out without Pinegrap AI).
