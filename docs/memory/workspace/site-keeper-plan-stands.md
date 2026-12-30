---
name: site-keeper-plan-stands
description: A duty of the Site keeper asked about again ("Change", then "Continue"): what stays for the same words, what is offered switched off, how a right that goes is told
---

## Why did the keeper stop publishing though nobody changed the duty's words?
- The plan is read from the words by an assistant and its answer varies. The new answer replaced the allowed duty whole, so a right it left out was gone once a person allowed the plan, told by one grey note alone.

## What stays when the words are the same?
- The same means letter for letter, but for spaces at the start and end.
- Every right as it stood: `ws_keeper_plan_stands()` (`site_keeper_plan_stands.php`), after the answer's check at "Continue" and after an answered question. Areas with their level and scope, publishing, single changes by name, after the web, at night, single changes after words from outside, records, addresses, web search, services and their tools, wakes, how it reports, and that the duty can be done at all.
- Had the same fault: all of these. Did not: words from outside, "Do not touch", a service's tick, the daily number (`ws_keeper_plan_over()` keeps those).
- Never past the site's own lists: what the site no longer has, or a lower level it now allows, goes with its note; the cut to the rights of who allows follows as for every plan (`ws_keeper_plan_cut_new()`).
- "What I do" is the new reading's only where that reading left nothing out; otherwise the old one stays, as it fits the rights that stay.
- The person still allows the plan. Records, addresses and wakes a new reading adds come as new, under "New since".

## Can a right come back that a person turned off?
- Not by itself. An act the allowed duty lacks, asked for with words that stood in it already, is drawn with its switch off and "Not allowed until now, so it is off." (`ws_keeper_plan_unticked()`); the person may turn it on. Asked for with new words it is on, as in a first plan.
- Publishing turned on so makes the duty report at once (`ws_keeper_permission_allow()`).
- Architect (2026-12-30): the two cases are not told apart; with the same words a reading alone neither adds nor drops a right.

## What if the words did change and a right goes?
- The new reading holds, and the card says it in the open under "Allowed now, and gone with this plan" (`ws_keeper_plan_lost()`, `ws_keeper_allow_lost_html()`): "Until now it publishes by itself; once you allow this plan, it does not any more.", a level from and to, one line for a duty that can no longer be done.

## Why did a note say "Publishing: left out" under a publishing switch that was on?
- The note was wrong, not the switch. A page the duty made (`publish`) and an article (`form.update.complete`) are two ways to publish with one name on the screen; the answer often names both, and the one with no area behind it is dropped with a note.
- `ws_keeper_notes_left()` draws no note that calls a right left out while the duty holds it, for every code. A new code that says so gets its line there and in the test.

Tests: `tests/site_keeper_plan_stands_test.php`.

Related: docs/memory/workspace/site-keeper-plan.md, docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/keeper-permission-step.md, docs/memory/workspace/site-keeper-publish-day.md
