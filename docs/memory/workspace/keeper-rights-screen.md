---
name: keeper-rights-screen
description: "Not used in the last 90 days" on the Site keeper's card "Permission" (site_keeper_rights_screen.php) and the inbox line that asks for the look; what each line says and what "Remove" takes
---

## What does it show?
- One line for each right no run used since the last 90 days, with its duty and "Remove". It is there only when something is unused, the permission is that old and the person may change it.
- The words are the difference between the plan and the plan without that right (`ws_keeper_plan_difference()`), so what falls with it is named too. A right whose removal changes nothing is not listed.
- A right that is all a duty may do ends the duty, and the line says so. Symptom while it was written: the difference alone called it "A new duty".

## What does "Remove" take?
- `ws_site_keeper_right_remove` with `duty|kind|right`. It works out the unused rights again and takes the one that is still among them, so a right used in the meantime stays. It then counts as a look (`ws_keeper_rights_looked()`).

## Why does the inbox line have an address of its own?
- It goes by the road of a flow that did not start (`ws_flow_start_missed()`), whose title is "A flow of yours did not start" and whose address is Flows: nobody found the permission from it.
- The numbers of the lines that asked are kept in the row `ws_site_keeper_rights_look` (`told`, the newest 200), so no column was needed. `ws_inbox_flow_missed_said()` asks it.

Tests: `tests/site_keeper_rights_screen_test.php`, `tests/site_keeper_week_test.php`.
Related: docs/memory/workspace/site-keeper-oversight-parts.md, docs/memory/workspace/keeper-running-screen.md
