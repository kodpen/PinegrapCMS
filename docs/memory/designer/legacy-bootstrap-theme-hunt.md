---
name: legacy-bootstrap-theme-hunt
description: The bug hunt in a Legacy design's Theme file read as a palette (LB7) and the theme parts' designer twins on the trial design (LB6), 2026-12-19: what was fixed, what read clean, what is left
module: legacy_bootstrap_theme
---

## Which area was it?
- `includes/fn/legacy_bootstrap_theme.php`, `legacy_bootstrap_twins.php`, `legacy_bootstrap_trial.php` and the "Towards Bootstrap 5" branches of `legacy_to_designer.php` ([[legacy-bootstrap-theme]], [[legacy-bootstrap-twins]], [[legacy-bootstrap-trial-design]]). The converter was hunted before ([[legacy-bootstrap-hunt]]).

## What was fixed (#16949)?
- Within one sheet the first rule naming a colour or a font won; the browser takes the later one, an `!important` one over a plain one. `pg_lbs_theme_read()` now picks so, and `pg_lbs_theme_rules()` keeps a repeated property in its last place unless only the earlier one is `!important`.
- "Make a palette and a look from the Theme file" wrote `trials.json` back without the trial lock: a trial made or deleted at the same moment lost its record, and the card no longer listed it to delete. `pg_lbs_theme_make()` now takes `pg_lbs_trial_lock()`.
- Two sliders with the same slides in one tree got one carousel id (`legacy-slider-<hash of the node>`), so the second one's arrows and dots moved the first. The pass now gives `-2`, `-3`.
- A Lightbox2 link's caption (`data-title`) was lost: Fancybox reads `data-caption`. Copied, in tree links and in HTML text (`pg_lbs_twin_html_links()` now works tag by tag).

## What was read and found clean?
- Colour values (`pg_lbs_theme_hex()`: short and long hex with alpha, rgb/hsl in both syntaxes, names, `!important`), comments and `//` lines in the starting theme (`theme-blue.css`), the imported colour sheet, fonts and their quoting, the look's token block, the name, the reuse of the made pair, the card's escaping.
- Photo twins (address escaping, own style kept, video covers kept), the sheet copies' selectors, slider kinds and shapes, the twin script rows and Fancybox rows, the trial's take-back and its lock, the screen's role gate (`validate_area_access(..., 'designer')`) and token.

## What is left?
- A carousel id is only unique within one tree; a shared part whose id the page already holds is drawn with a free one (`shared-component-fresh-ids.md`).
- A grid link in a twinned `.lightbox-grid` gets `data-lightbox` back from scripts.js; while Lightbox2's row stays on (a lightbox kept elsewhere) Lightbox2 opens it instead of Fancybox. One lightbox, the old one.
- `pg_lbs_theme_rules()` splits declarations at a `;` inside `url(data:…;base64,…)`; a colour after such a URL in one `background` is not read.

Related: docs/memory/workflow/bug-hunt.md
