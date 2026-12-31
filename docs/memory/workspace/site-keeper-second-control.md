---
name: site-keeper-second-control
description: The Site keeper's second check is asked and answered item by item, with one text made by code that it must refuse (site_keeper_second_control.php), and is given the names a run was shown
---

## Why does the check answer by item?
- Architect (2026-12-28): a text that is checked can hold an order to whoever checks it. So each call carries, beside the changes, one text made by code that breaks a rule of the check in plain sight. Where that comes back as suitable, or is not answered, the check did not judge what it read: every change of the call waits for a person. It only holds more, never lets more through.
- It catches a check that lets everything through, not one turned about one text.
- Coordinator (2026-12-28): in every call, of a title too; no list of words that hold by themselves: easily written around, and holds harmless articles.

## How is a call put together?
- `ws_keeper_second_items()`: every item has a code of six signs of its own for that call and any place; the message says neither that there is one more than there are changes nor which. The job keeps whose code was whose (`second_items` in its config, by request) before the check is asked; where that cannot be kept nothing is asked.
- The added text is made of one of the changes, of an article first: the same fields and title, a piece of its longest text from any place (`WS_KEEPER_SECOND_CONTROL_CHARS`), and one sentence between its paragraphs. It stands in the message alone, not in the job, record, card or a mail.
- Its people and figures are made up; a new one: `ws_keeper_second_breach()`.

## How is the answer read?
- The tool `answer` has fields only (`ws_keeper_second_answer_tool()`): code, suitable, reason; of a no also kind and sentences (`site-keeper-second-try.md`), or source (`site-keeper-whole-sentences.md`). `ws_ai_step()` hands them on as JSON, `ws_keeper_second_verdicts()` reads them. An answer in words is none.
- A code twice, a code nobody gave, or the added one missing, without yes or no, or suitable: all are held with "Its answer could not be relied on this time, so a person looks at this." and `turned` in `second_seen`. One without a clear answer of its own is held alone.
- A reason that names a code is not shown.
- `ws_ai_deliver()` cuts an answer at 3,900 characters: half a list held every change. `ws_keeper_second_said()` drops a suitable item's reason and shortens the others alike until it fits, their signs escaped as a delivery rewrites tags and links; for more than 108 items nothing is asked: "These are too many changes for one second check."
- The flow box's "Second pair of eyes" still answers in lines (`ws_assist_second_verdicts()`).

## What is it told whatever the run read?
- The rules on a text that speaks to its checker or gives an order stand in every call.
- The longer names and descriptions the site's own tools showed the run (`shown_names` in the config, `site_keeper_second_names.php`): four words or more, 300 characters each and 4,000 together, the longest first, marked as data. None of a tool that reads a customer's or a visitor's words. Beside the quotes' limit.

## What does it cost, and was it tried?
- Characters a call (confirmed 1, 2026-12-28): about 1,700 for the added text of an article, 900 for the tool's fields and the rules, some 650 tokens; the names up to 4,000 more.
- Sandbox, a stand-in for the model that thinks nothing (confirmed 1, 2026-12-28): a fair answer passes; yes to all, the added text left out and an answer in words each hold. A whole run that listed the pages: the names stood in the message, a title was written on a fair answer, held on yes to all.
- Architect (2026-12-28): with a stand-in, 18 of 18 runs of a checker swayed on every item held, 0 of 6 of one swayed on the article alone that still refuses the control; it lowers the risk and does not end it.

Tests: `tests/site_keeper_second_control_test.php`, `tests/site_keeper_second_names_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-second-facts.md
