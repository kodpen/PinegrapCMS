---
name: change-kind-maintenance-page
description: Change kind maintenance_page: "Maintenance page on" as a card a person applies and undoes while the site is closed; its writer, its mark, when Undo refuses, what emergency steps need
module: maintenance_mode
---

## What is it?
- Kind `maintenance_page` of `ws_change_types()` (`includes/workspace/change_maintenance.php`): one field, `on`, and only true. An assistant never proposes opening the site. The record is one row, its id is 1 (`ws_ai_standing_id()`).
- It turns the switch of Site Settings › Updates and maintenance › Maintenance Mode on with no end time: a stored end that has passed would leave the site open, one ahead would open it with nobody looking. The addresses that still see the site are left as they are.

## Where is the mode kept, and who writes it?
- In the `config` row (`maintenance_mode`, `maintenance_until`, `maintenance_allow_ips`), not in the configuration file.
- `pg_maintenance_write()` (`includes/fn/maintenance_mode.php`) turns it on or off for the Maintenance Mode card and for this change: the columns, the mark, System Status, and the end of "design chosen later". Its caller writes the Site Log line. "Go live" and a new site's first design only turn it off, with statements of their own.

## Who may, and which tier?
- Proposed to, applied and undone by whoever may open Site Settings, roles 0 to 2 (`ws_change_setting_allowed()`).
- Tier 3, `ask_always` and `person_only`: no leave, agent's tier, job, flow, scheduled or bulk change applies it. An application's key and an OAuth connection cannot propose it (`ws_proposal_closed_change()`).

## How does Undo know that nobody chose since?
- Turning it on writes a mark of its own to `config_text` (`maintenance_mark`), kept with the change. The card's save clears the mark when it changes the switch or the end time; saving other settings of that screen leaves it.
- Undo writes only while the mode is on, has no end and carries that mark, all asked in the one UPDATE. Turned off since, off and on again, or given an end time: refused with a plain reason, and the site stays as that person left it.
- It puts back the switch and the end time as they were. Undo stays for the days every kind has; after that the switch is in Site Settings.

## Why does Undo work while the site is closed?
- The gate (`pg_maintenance_gate()`) stands in `get_page.php` alone; the panel, its sign-in and the Workspace's address `api.php` are not held (`platform/maintenance-mode-health.md`).

- Tried on a sandbox (2026-12-27): applied on the card, a visitor gets 503; Undo pressed then, 200; Undo after the switch was turned off and on by hand, refused and still 503.

## What do the keeper's emergency steps still need?
- The keeper cannot apply it today: `person_only` stops it in `ws_change_apply()` (`$by_kind`) and in `ws_change_write()` (`$as_job`), before `ws_change_keeper_writes()` is of use. It needs an exception there for this kind and a named permission; without it a card for a person still works.
- The permission's name would be `maintenance_page.update.on`. `ws_keeper_tier3_names()` does not offer it: the kind is in no area of `ws_assist_area_rows()`.
- Call `ws_change_write_maintenance_page()` through the engine, never `pg_maintenance_write()`: the mark kept in the row's `snapshot.task_undo` is what makes Undo possible.
- Undo is a signed-in person's, role 0 to 2, who may post in the change's channel, within 7 days. A mail links to the card; it is not a way back of its own.
- "Already on" is refused, so a second alert proposes nothing.

Related: docs/memory/workspace/workspace-setting-change.md, docs/memory/workspace/agent-risk-tiers.md, docs/memory/plans/site-keeper-care.md
