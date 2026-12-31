---
name: site-keeper-left-out-told
description: The step "Permission" of the Site keeper: why what was left out does not deny the right to send e-mail; the question defines `report` (site_keeper_plan_ask.php) [decision]
---

## Why does a card not say that it has no right to send e-mail?
- Architect (2026-12-31): what is left out does not contradict the row "How I tell you" of the same screen, and it is the question that provides it. No list of words hides an item on the screen: what the plan holds in `cannot` is drawn as it is.
- The keeper's report to the person is the site's own mail, not a right of the assistant. The question asked for the field `report` and never said what it is, so the assistant took telling the person for a right it lacks and wrote it into `cannot`.

## What does the question say of the report?
- One rule, `- report:`, in `ws_keeper_ask_messages()` (`includes/workspace/site_keeper_plan_ask.php`): the e-mail the site itself sends to the person who wrote the duty; it needs none of the rights in the lists and is never written into `cannot`.
- An e-mail to anybody else (customers, the team, a newsletter) is not the report: where the lists do not hold it, `cannot` says so.
- The default is `summary`; `at_once` only where the duty's own words ask to be told at once. The code reads any other value as `summary` (`ws_keeper_duty()`), and the site itself makes a duty `at_once` when a right to publish is newly given (`site_keeper_permission.php`).

## What was counted?
- With a real model, 15 plans of duties that publish: without the line 10 items denied the mail; with it 0 of 15, and the report read `at_once` in all 15 (confirmed 2, 2026-12-31).
- A duty that asks for an e-mail to newsletter customers: with the line the true limit was still written, 6 of 6 (confirmed 2, 2026-12-31).
- Three duties that do not speak of e-mail gave `summary`, 3 of 3; before the line all three gave `at_once`.
- The second count was made on the landed code: the questions built on a copy and asked of a real model, the functions the screen calls counted, the screen not opened. The rest of the plan was the same in the 15 that publish: the right to publish, the sources, the log level.
- In 3 of the 21 plans `cannot` says that a person sets how many articles a day. True, and its box is in the plan: no fault.
- A closed list of words that hid such items on the screen (#23763) removed 0 of the 10, as real sentences always hold a word more; it could also hide a true limit. It is gone.

## Why does an old plan still show it?
- `cannot` is stored with the plan. The item stays until the duties are read into a plan again.

Tests: `tests/site_keeper_plan_ask_test.php`.

Related: docs/memory/workspace/keeper-permission-step.md, docs/memory/workspace/site-keeper-plan-question.md, docs/memory/workspace/site-keeper-report.md
