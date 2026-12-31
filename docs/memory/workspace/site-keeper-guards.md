---
name: site-keeper-guards
description: What the Site keeper leaves alone whatever its permission says (site_keeper_guards.php): the "Do not touch" lines, a record that waits for an approval, a locked layer; an act done once, an update
---

## What does it never touch by default?
- Four lines (`ws_keeper_touch_topics()`): legal pages; cart and checkout pages; prices, discounts and tax; the home page's design. Asked at the gate for every change (`ws_keeper_leaves_alone()` in `ws_assist_gate()`), as the box's own "Do not touch" is: such a record is read at most, never proposed.
- They are worked out from the site as it is now, not from a filled list: a legal page made tomorrow is behind them too. A legal page is the terms of a checkout, the KVKK page, the cookie banner's policy, or one whose address says so (`pg_site_legal_items()`). A checkout page is one by its type or by the widget on it (its row in the type's table). An offer is a discount as a whole.
- A tier 3 name in the permission (`product.update.price`) does not open a line; the Permission step says so beside the line (`keeper-permission-step.md`).
- Payment settings need no line: settings are in no permission.

## Who takes a line off?
- A person, for one duty: `touch` of the duty, set by `ws_keeper_plan_switched()` (`$on['touch'][key]`). As with "May change the site after reading from outside", no answer of an assistant brings it, and it stands for the duty's words as they were. `ws_keeper_touch_lines()` gives the screen its rows.

## What does a person hold back?
- A record an approval request is open for (`ws_approvals`): "Not done: it waits for an approval".
- A locked layer: `edit_canvas` with an unlocking step is refused for a keeper's job. A job changes only the designs it made itself, so this meets a layer locked since.
- A site record has no lock of its own in the software (looked for 2026-12-27); notes have one, and the keeper reads none.

## Is an act done once?
- `ws_keeper_did_before()` asks the journal (`ws_ai_changes`) of the same duty before a change is applied: a new record by its kind and name, a message, parcel or money by its record and all it says. A task, a note, an appointment and a channel's message are left out: a daily duty makes "Check the stock" every morning. The second one stays a proposal with the reason on its card (`repeated` of `ws_keeper_held_more()`). An undone one may be done again; known for 90 days.
- One whose name could not be read counts as done before.
- A change of a value needs none: it is refused as no change.

## What about an update?
- `ws_keeper_updating()`: files are being replaced (the updater's claim, at most two minutes old) or the database waits for its upgrade. No duty starts, starts by event are kept, a run at work is told to call no more tools, and what the quiet hours hold stays held.
- After it `ws_keeper_tools_look()` (every ten minutes, one row `ws_site_keeper_tools`) lays what each duty rests on against what it was: the kinds and actions of its areas, its tier 3 names, its kinds to read. A duty where one of them came or went is paused, named in a mail (`tool_changed`), and goes on by `ws_keeper_duty_resume()`. A new field is no other tool.

Tests: `tests/site_keeper_guards_test.php`, `tests/site_keeper_gate_test.php`.
Related: docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/workspace-flows-assist-never-owner.md
