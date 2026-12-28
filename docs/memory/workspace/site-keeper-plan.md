---
name: site-keeper-plan
description: The Site keeper's plan (site_keeper_plan.php): what one duty's entry holds, how the assistant's answer is checked against the site's own lists, the cut to the rights of who allows it, the estimate
---

## What is the plan?
- One entry a duty, made of the assistant box's own parts (areas, levels, tier 3 changes, sources), worked out by the keeper's assistant from the duties' texts and checked by the site.
- `includes/workspace/site_keeper_plan.php`, loaded by its caller. Tests: `tests/site_keeper_plan_test.php`.

## What does an entry hold?
- `ws_keeper_duty()` is the one reader of the shape: key, ready, text (the administrator's, never the answer's), name, does, can, cannot, notes, wakes, areas, scope, publish, tier3, reads, because, web, web_search, mcp, report, and the estimate's figures.
- `ws_keeper_plan()` reads the stored text: `v` is 1; another version or a text that cannot be read is no plan, so nothing is allowed.
- What is not named is not allowed.

## What do the next steps have to use?
- A duty's flow box is filled from `ws_keeper_duty_box()`, never from the entry: `ws_step_assist_normalize()` gives a missing area its default, "Proposes" for seven of them.
- The gate of a keeper's run asks `ws_keeper_allows()` and `ws_keeper_allows_tool()`: the box's own gate reads every kind outside the areas and has one switch for all of tier 3.

## Why has it `reads`?
- A kind of record in no area (order, contact, invoice, booking) is always read at a job's gate (`ws_assist_area_level()` answers read), so areas alone would let a keeper read customers unsaid. One not named here is off.

## How is a tier 3 change named?
- `product.update.price`: `ws_keeper_tier3_names()` walks the areas' kinds and the catalogue with the gate's own questions, so there is no second list.
- Architect (2026-12-27): what is asked of a person every time (a product on sale, an offer switched, a submission completed) stands by its name with its quote too (`ws_keeper_by_name()`); "Applies" of its area never covers it.
- Not offered: a field that holds an e-mail address.
- Architect (2026-12-27): a deletion stands by name (`page.delete`) with its quoted words only for the site's own keeper (Pinegrap AI, a model assistant), and only of a kind that goes to the Recycle Bin; never for an outside agent, never for good. `ws_keeper_may_delete()` says so and is asked again at a run, as a site may lose its bin.
- A kind that joins the lists later is in no older permission.

## How is the answer checked?
- `ws_keeper_plan_check()`: "Applies", publishing and each tier 3 name stand only where the answer quotes words that are in the duty's text; else "Applies" becomes "Proposes" and the others go. It proves the words are there, not that they were read rightly: the card shows them (`because`).
- A narrowing that cannot be kept whole would widen the area, so the area is only read. An outside address stays only where its host is in the duty's text.
- `ws_keeper_never_topics()` lists what no permission holds. Notes are codes with what they are about, so each reader gets them in their own language.
- An MCP tool is kept with the mark of its definition: one that changed or came later is outside (`ws_keeper_allows_tool()`).
- `ws_keeper_plan_cut()` lowers a plan to what a person holds; who holds nothing gives nothing.

## How is a wake kept?
- The scheduler's rule without its first day, or an event of the site; at most 3 a duty. A flow has one start box, so a rhythm and an event need two starts (`site-keeper-actor.md`).

## How is it estimated?
- `ws_keeper_plan_estimate()`: runs are counted from the wakes, tokens a run are the assistant's guess. Duties are laid on the days of the week in order; one that lifts the heaviest day over the share does not fit.

## What can no duty do today?
- No area changes an order. "Watch the site" reads alerts, firewall counts, backups, missing pages, jobs, under `reads` (`watch-reads.md`); "Watch security": `keeper-security-duty.md`.

Related: docs/memory/workspace/workspace-flows-assist-areas.md
