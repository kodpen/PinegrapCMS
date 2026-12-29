---
name: keeper-permission-while-proposing
description: What the Site keeper's screens say and offer while it does nothing by itself (WS_SITE_KEEPER_ALONE false): duty cards, ready duties, hand_over, a run that wanted more
---

## What does a duty's card say while the keeper does nothing by itself?
- Every right the plan holds stands under "What I propose, and you decide" (`ws_keeper_duty_proposing()`, `site_keeper_allow.php`), publishing and each named change too, and the pill says "Proposes". No switch asks about an act of its own, as both positions would do the same: "What I do by myself", the number of articles a day and the reading from outside are not drawn.
- The step "Permission" follows the site's switch (`WS_SITE_KEEPER_ALONE`), the keeper's page the yes that was given (`ws_keeper_acts_alone()`). "New since you last allowed it" goes through `ws_keeper_asks_shown()`.
- Rights are kept as the plan holds them. Once the switch is on, the one yes names what each duty then does by itself (`keeper-older-permission.md`).
- Before, one sentence above the cards said that nothing is changed, and the rows under it promised "without asking you".

## What do the ready duties order then?
- `ws_keeper_ready_duties()` has other words for "Follow the orders", "Write a blog post" and "Mend the pages": they propose or only tell. A duty somebody saved keeps its words when the switch is turned on.
- The tool `hand_over` is given to a run only where the keeper acts by itself: it was refused each time, which cost tokens and left a refusal in the report.

## When does a run say that it wanted something outside its permission?
- `ws_keeper_run_wanted_more()`: on a refusal a wider permission would help. Not on `unsaid`, `unread`, `twin`, `own_twin`, `dismissed`, `dismissed_twin`: what stands already or was turned down is no missing right.

## What does "Start now" of the trial week answer when no week runs?
- That the keeper has changed in the meantime; nothing is written and nothing logged.

Tests: `tests/site_keeper_allow_test.php`, `site_keeper_screen_test.php`, `site_keeper_runs_test.php`, `site_keeper_permission_test.php`.
