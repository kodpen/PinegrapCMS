---
name: bug-hunt-areas-roadmap-templates
description: Bug hunt of the team's roadmap templates (2026-12-08): Save as team template, the chooser, Team templates under New roadmap, delete, the draft; four fixes, what read clean, what is left
---

## Which area was it?
- The team's roadmap templates (`workspace/workspace-roadmap-templates.md`): `includes/workspace/roadmap_templates.php`, "Save as team template" and its chooser in `workspace_my_calendar_roadmap.js`, "Team templates" under "New roadmap" on a customer's card (`templatesPart()` in `workspace_customer.js`), the `&template=` draft in My calendar. `actions.php` and `customer.php` were read only.

## What was fixed?
- A timed plan over several days kept as a template ended an hour early or late when the template was used across a clock change (Fri 09:00 to Mon 17:00 used on the October weekend ended Mon 16:00): the length was counted in absolute minutes. `ws_roadmap_template_from_plan()` now counts calendar days and the end's time of day, and `ws_roadmap_template_shift()` places the end by calendar days (test `..._timed_end_keeps_its_clock_across_a_clock_change`).
- "Save the template" in the chooser stayed disabled after a failed save (the drawer refused, or the server refused the template): the person had to Cancel and start again. It comes back now.
- When the template was refused after the plan was saved ("Add a step to the roadmap first." for steps with no title), the drawer had closed and stayed closed: it opens again on the plan.
- Deleting a team template on the card left "Show all (n)" with the old count, kept a row past the first five hidden while only four showed, and left the "Team templates" heading with no row after the last one: the part is drawn again from the templates left.

## What was read and found clean?
- The rights (`can_change`, `can_delete`, Designer above Manager, the gone maker through `ws_people()`), the 200 limit, the replace path (`AND user_id`), escaping of titles in SQL and on screen (`textContent`), the all-day day count and the draft's first step today, the guest and non-member refusals.

## What is left?
- The chooser's "In place of" lists only the maker's templates among the team's 100 latest (`WS_ROADMAP_TEMPLATE_LIST_ROWS`): an older one of theirs cannot be replaced. A fix needs a "mine" read in `actions.php`, read only for this hunt.
- The card's row says "1 steps · <maker>" for a template of one step: `cust_template_meta` has no `_one` form; the strings live in `customer.php`, read only for this hunt.
