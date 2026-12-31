---
name: site-keeper-upkeep
description: How the Site keeper's notebook is kept clean (site_keeper_upkeep.php) and what it learns from an Undo (site_keeper_lesson.php): which lines go, removed lines, the kind of change paused after two Undos
---

## Who cleans the notebook?
- Architect (2026-12-27): the site, without an assistant: an assistant's run over all pages would carry one duty's words into another's page, and an order hidden in a line could talk it into dropping one. It is no flow and no entry of the permission.
- `ws_keeper_upkeep()` from the hourly job, once a week by its own row `ws_site_keeper_upkeep`; one page at once when it passes 80 %.
- Merging by meaning is the duty's own run's, which sees its own page alone.

## Which lines go?
- A repeat (the one with the mark of words from outside stays), a line a newer one of its kind and matter replaced, a wait for a cancelled order or a closed task, a line whose record the keeper can no longer read, the page of a duty taken out.
- Stay: a decision when its record closes, how far a run looked, a line a person put back or corrected.
- Architect (2026-12-27): neither the site nor a run drops a lesson; only a person does. A removed duty's lessons stay on its page.
- While the keeper is paused its records cannot be read, so nothing goes for what they say.
- An ended keeper's lines go as a whole, lessons too, unless a person keeps them for a new one (`site-keeper-removed.md`).

## What are removed lines?
- They stand 30 days and can be put back; `ws_memory_sweep()` then deletes them. Nothing else deletes a line but an administrator.

## What does it learn from an Undo?
- `ws_agent_undo_said()` calls `ws_keeper_lesson()`: one line a run and kind of change (`page.update`) on the duty's page, also while the keeper is paused. `ws_keeper_lesson_why()` adds the reason of the person who undid it.
- Undone in two runs, that kind is paused in that duty (`ws_keeper_paused()`), and the summary names it. Several changes undone from one run count once. Deleting one of the two lessons ends the pause.
- A proposal the pause meets on its card says so and names the notebook (`undone` of `ws_keeper_apply_why()`), only where the gate would let it through without the pause (`as_unpaused`); what the permission no longer holds still says `permission`. That change waits for a person also once a lesson is deleted; the kind goes on with the next ones.
- Nobody is told at the moment the pause begins: the summary mail, the notebook and the held card say it.
- A "Dismiss" leaves a line too, which pauses nothing: `site-keeper-dismissed.md`.

## What of "Good" and "Not like this"?
- `ws_keeper_judge($viewer, $job_id, $good, $why, $now)`, an administrator, for a run that ended: a lesson with the matter `run.good` or `run.bad`, which pauses nothing. "Not like this" needs words; they keep the rule of a notebook's line. The same run judged again takes the place of what was said; a "Good" with no words that of the last such one.

## What does the summary say?
- Lines cleaned, how full the fullest page is, a full page by its duty, a changed way of working, paused kinds (`ws_keeper_notebook_figures()`).

Tests: `tests/site_keeper_upkeep_test.php`.
Related: docs/memory/workspace/site-keeper-notebook.md, docs/memory/workspace/site-keeper-summary.md
