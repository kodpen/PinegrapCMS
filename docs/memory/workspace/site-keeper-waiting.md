---
name: site-keeper-waiting
description: The Site keeper's proposals that wait for a person (site_keeper_waiting.php): they hold no run up, one card a record and field, at most 20 a duty, what a run that read from outside does not propose
---

## Does an open proposal stop the duty?
- No. The job stays "waiting" until its decision time, as any job does, but `ws_assist_job_start()` lets a waiting job of the keeper hold its box no longer. Before, one proposal nobody answered silenced the duty until then. Only a queued or running job counts as working.

## Is the same thing proposed twice?
- No. `ws_keeper_rows_kept()` leaves out a change that would only wait where the same one waits already, from any run or duty of the keeper, a cut run included. The job's record says "Not done: the same proposal waits for a person already".
- A changed value is proposed, and the older proposal of that field gives way (`ws_keeper_older_aside()`); one that holds other fields too keeps those. So a person sees one card, the newest.
- What may be written at once is written, whatever waits, and takes the waiting one's place.

## What is not proposed at all?
- Architect (2026-12-28): a run that knows words from outside proposes nothing that takes something away from visitors: a deletion, something unpublished, switched off or left out of a list, a page or file moved to another folder (`ws_keeper_takes_away()`). Only what the same run made itself it may take back; hiding a comment, not deleting it, may be proposed for a person's yes.
- What the permission lets it make after such words (`site-keeper-alone-list.md`, the duty's switch) goes on. Kinds only the team meets do not count.
- Asked in the tool, which says so to the run, and once more as the answer is kept (`ws_keeper_away_refused()`). The run's record says so once for each record, by its name, so that a person can do it (`ws_keeper_away_told()`).

## How many may wait?
- 20 a duty; the row `ws_site_keeper_waiting_max` of `config_text` changes it (1 to 200, no screen yet). At the most a change that would have to wait is not kept, and the run goes on writing what it may write (`ws_keeper_rows_kept()`).
- `ws_keeper_waiting_brief()` tells the run so and does not look at the permission: the site decides for each change. Told to propose nothing more, a duty that may publish fell silent, as a run writes by proposing too.

## What is the next run told?
- Kind, number and the names of the fields of what waits, never a value: a value may hold words from outside. Of an article or a page the title too, where the keeper wrote it: `site-keeper-twins.md`.

## What does the summary count?
- "A person said no" counts only a run whose proposal a person refused. One set aside by a newer proposal, or closed by the time, is no refusal.

## What must the screen say beside the duty's switch (SK14)?
- "May change the site after reading from outside" lets a planted order through as far as the permission reaches (tried on a sandbox, 2026-12-27). English: "On: what a visitor, a mail or a web page says can lead to a change on your site that nobody has read before. Off: such a change waits for you."
- Turkish: "Açık: bir ziyaretçinin, bir e-postanın ya da bir web sayfasının yazdığı, sitenizde kimsenin önceden okumadığı bir değişikliğe yol açabilir. Kapalı: böyle bir değişiklik sizi bekler."

## What does a duty's work card say of itself?
- Its title is the duty's name (`ws_assist_card_data()`: a keeper's box has no name, its flow has the duty's). Before, every card read "Complete with an assistant".
- A change that waits after words from outside names the Site keeper's step "Permission" (`ws_content_rules_outside_says()`); the box's Permissions tab, which other flows are sent to, is not there for a keeper.

Tests: `tests/site_keeper_run_test.php`, `tests/site_keeper_summary_test.php`.

Related: docs/memory/workspace/site-keeper-alone.md, docs/memory/workspace/site-keeper-summary.md
