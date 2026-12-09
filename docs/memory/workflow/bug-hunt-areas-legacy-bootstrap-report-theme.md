---
name: bug-hunt-areas-legacy-bootstrap-report-theme
description: The bug hunt in the Towards Bootstrap 5 report, the Theme file read as a palette and look, and the theme twins (2026-12-09): what was fixed, read clean and left
module: legacy_bootstrap_theme
---

## Which area was it?
- `includes/fn/legacy_bootstrap_report.php`, `legacy_bootstrap_theme.php`, `legacy_bootstrap_twins.php` and their tests ([[legacy-bootstrap-card]], [[legacy-bootstrap-theme]], [[legacy-bootstrap-twins]]).

## What was fixed?
- Colours in other CSS forms were not read: `hsl()`, `rgb(71 180 117)`, percentages, #rgba / #rrggbbaa, `!IMPORTANT`. The palette took the link colour or the most used one instead. `pg_lbs_theme_hex()` reads them all.
- A `@media` rule written before the page-wide one won (a phone's red over the desktop's green, a phone's font). Page-wide rules are read first; `@font-face` is no longer read as a rule.
- A light `.bg-dark` stopped the body text colour being tried: the palette got #292929. Now the body colour is tried next.
- A font list with an open or stray quote (`"Open Sans, sans-serif`) went into the look and its open string swallowed every token after it. The list is refused.
- A Legacy design named in Cyrillic or Arabic letters got "Please enter a valid theme name." and no palette: the files are named `Legacy <id>`.
- Make sent twice wrote a second palette and look (`palette-<name>-2.css`). The pair made before is put back on the trial.
- A photo address with a backslash broke the twin's url() (a CSS escape): written %5C.

## What was read and found clean?
- Report: Bootstrap 3 found by the framework row (address and banner versions), the left-out rows, a design with no pages (0 and 0, files left out still listed), shared parts read once through nested parts, the Theme file listed once, script calls, escaping of every name and label.
- Theme: the imports (comments, url(), names only), the sheets' order, the card's escaping.
- Twins: a holder with two images or none is kept, a local video's cover (scripts.js finds it as Play's sibling, so a direct child only is right), the slider shapes and ids (5.3.8 escapes a target id), lightbox names in HTML text, the `.legacy-photo` selector copies.

## What is left?
- Make saves the palette, then the look: when the look fails, the palette file stays and a new Make writes `-2`. Rare (a full disk); left.
- An unquoted `data-lightbox=x` in HTML text is not turned to Fancybox; it is counted as kept, so the lightbox script stays and it still works.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/legacy-bootstrap-theme.md
