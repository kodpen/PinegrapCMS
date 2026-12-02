---
name: prototype-viewer-sizes
description: The prototype viewer's device switch "Desktop", "Tablet", "Phone" (PF1): the page's frame at 768 or 390 px, pg_proto_size kept in this browser, the bar's own pg-proto-btn buttons
module: prototype
---

## What does the switch do?
- In the viewer's bar (`prototype.php`, `pg_proto_shell_html()`), before Close: `#pg-proto-sizes`, a group "Device size" of three buttons "Desktop", "Tablet", "Phone" (icons `bi-display`, `bi-tablet`, `bi-phone`).
- Desktop fills the window as before. Tablet draws the page's frame 768 px wide, Phone 390, centred on the bar's ground with a hairline (`body[data-size]`, the shell's inline CSS).
- Words from 1,100 px; below, the icons alone, named by their tips. Under 768 px the switch is not drawn and the page fills the window.
- Drawn only with a page in a frame: no switch on an error, the empty state or the password form. The phone link (`prototype_phone_view.php`) has none.

## Where is the choice kept?
- `localStorage` `pg_proto_size` ("tablet" or "phone"; anything else is Desktop), read and written inside try and catch, so a browser without storage plays at Desktop. The shell's script sets `data-size` on `body` and `aria-pressed` on the buttons.

## What follows the frame?
- Comment mode's pins and the "Review this page" box place themselves by the frame's rectangle, so they follow it at Tablet and Phone (`designer-prototype-comments-viewer.md`).

## How are the bar's buttons drawn?
- Every button of the bar is `pg-proto-btn` (square: `pg-proto-icon`), the page's own class drawn as the look's outlined button from the page's `--pg-*` tokens, since the viewer loads no panel stylesheet. It outweighs the `btn-solid` / `btn-outline` the review box's choices toggle. The switch's buttons join into one segmented row (`.pg-proto-sizes`).
- `tools/check_look_baseline.json` holds no entry for `includes/fn/prototype.php`.

## Which test?
- `tests/prototype_viewer_test.php`: the switch before Close with Desktop pressed, the key and `data-size` in the script, none without a page; `php tools/check_look.php`.

Related: docs/memory/designer/designer-prototype-viewer.md, docs/memory/designer/prototype-flow-viewer.md
