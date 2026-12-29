---
name: site-keeper-alone-list
description: The single changes a Site keeper's duty makes by itself after words from outside (site_keeper_alone_list.php): kind, field, allowed values; how it is checked and asked again
---

## What is the list?
- Architect (2026-12-27): a run that read words from outside makes only the changes the permission lists for it as kind, field and allowed values. `alone` of a duty: `{name: "stock.update.quantity", from: 0, to: 500, words}` or `{name: "product.update.enabled", values: [false], words}`. It stands in the stored permission's JSON; no schema step. A permission stored before it has none.
- `ws_keeper_outside_waits()` asks `ws_keeper_alone_holds()` first, `ws_content_rules_stamp()` too: every field of the change must stand in the list with a value it allows. One that does not, and the whole change waits.
- It opens nothing: the duty's area must apply, and a change that stands by its name must be named under `tier3`; else the entry goes (`ws_keeper_alone_settled()`).

## What may stand there?
- A switch, a named state, an amount or a decimal with a range, and the counts of `ws_keeper_alone_counts()`. Never a text, a mail, a new record, a deletion, publishing, or a whole number that may be a record's number; the team's own kinds need no list.
- Amounts are in hundredths, as a change writes them.

## How is an answer checked?
- `ws_keeper_alone_check()`: the quoted words stand in the duty's text; every value exists; the upper end of a range, and a lower one that is not 0 or the field's least, stands in the text as a number. What fails is noted on the duty's card and asks a person at a run.
- A new entry, a new value or a wider range is asked again, by the rights of who allows it now; a smaller one is not.

## Which records does it reach?
- Architect (2026-12-27): a run that a record's event woke reaches that record and those it points to, no other one it opened. `ws_keeper_points_to()` is the closed list, read from the site: an order points to the products of its own lines. An event that names no record reaches nothing, nor does a start whose key is not `at:` or `manual:`.
- Known: a wake by the clock is about no record, so there a planted order can have any record the run opened set to an allowed value. The card's sentence says so. A page's comment has no event, so such a duty wakes by the clock, as the ready one says (PR 22711: its text waited for the event, so its plan never woke); a review's event names its product.
- No area changes an order; whether one ever does is the owner's to decide.

## How is it shown?
- `ws_keeper_alone_head($duty)` over the lines, one `ws_keeper_alone_text($entry)` each; on the step "Permission" with a switch each (`ws_keeper_allow_alone_html()`), on the keeper's page as a fact, and in the history (`ws_keeper_history_text()`: its `about` is an entry, no name). "Turn off" goes through `ws_keeper_plan_narrow()` with `alone` => names.

Tests: `tests/site_keeper_alone_list_test.php`; on a sandbox with a planted order inside, outside and beside the list, and one that names another product than the order's, woken by the order and by the clock (confirmed 1, 2026-12-27).

Related: docs/memory/workspace/site-keeper-alone.md, docs/memory/workspace/site-keeper-plan.md
