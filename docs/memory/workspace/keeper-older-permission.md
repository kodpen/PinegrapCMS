---
name: keeper-older-permission
description: A permission of the Site keeper given before it worked by itself: its duties go on proposing until an administrator says one yes, on the keeper's page or from the summary mail
---

## What does a permission given before `WS_SITE_KEEPER_ALONE` allow?
- Architect (2026-12-28): a yes covers what the screen said when it was given. The duties of an older permission go on proposing until one confirmation; a permission given while the keeper acts by itself needs none.
- `alone` of the permission's JSON keeps it (`site-keeper-permission-kept.md`):
- `ws_keeper_allow()` writes the switch's value only where its last argument says that the person was shown the whole plan, and that is the step "Permission". Its page carries which sentence it showed (`data-alone`, sent as `alone`), so one opened before an update and pressed after it gives no yes. Any other caller (one duty's rhythm, one area, one service) leaves it as it was.
- A permission without the key is an older one. A narrowing leaves it.

## Who asks for it?
- `ws_keeper_acts_alone()` (`site_keeper_gate.php`) is the one question: the gate, the hand-over of a task, the look back at a mended page, the trial week's mail and the texts of the keeper's page. The constant alone is asked only where a permission is about to be given.
- A change that waits for the yes says so on its card (`yes` of `ws_keeper_apply_why()`); one the duty only proposes does not.

## Where is the yes given?
- On `site_keeper.php`, the card "May it work by itself now?" under the band: each duty with what it then does by itself, and one button (`ws_site_keeper_alone`, `ws_keeper_alone_allow()`). It takes the mark of what is allowed, so a plan changed meanwhile is shown again. It adds no right.
- The summary mail, daily or weekly, has the same part with a link to that card. The mail itself gives no yes.
- The history shows it as "Allowed again as it stood.".

## What does it not change?
- The trial week holds after the yes too. A card that waited before it still waits for a person.

Tests: `tests/site_keeper_permission_test.php`, `tests/site_keeper_kept_test.php`, `tests/site_keeper_gate_test.php`, `tests/site_keeper_apply_test.php`.

Related: docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-summary.md
