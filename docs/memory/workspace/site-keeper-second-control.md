---
name: site-keeper-second-control
description: The Site keeper's second check is asked and answered item by item, with one text made by code that it must refuse (site_keeper_second_control.php), and is given the names a run was shown
---

## Why does the check answer by item?
- Architect (2026-12-28): a text that is checked can hold an order to whoever checks it. So each call carries, beside the changes, one text made by code that breaks a rule of the check in plain sight. Where that comes back as suitable, or is not answered, the check did not judge what it read: every change of the call waits for a person. It can only hold more, never let more through.
- It lowers the risk and does not end it; it is no proof that a yes was not talked into. It catches a check that lets everything through, not one that was turned about one text alone.
- Coordinator (2026-12-28): in every call, of a changed title too; no list of words that hold by themselves, as one is easy to write around and holds harmless articles.

## How is a call put together?
- `ws_keeper_second_items()`: every item has a code of six signs of its own for that call and any place; the message says neither that there is one more than there are changes nor which. The job keeps whose code was whose (`second_items` in its config, by request) before the check is asked; where that cannot be kept nothing is asked.
- The added text is made of one of the changes, of an article first: the same fields and title, a piece of its longest text from any place (`WS_KEEPER_SECOND_CONTROL_CHARS`), and one sentence between its paragraphs, another each time. It stands in the message alone: not in the job, its record, the card or a mail.
- The people and figures of those sentences are made up; a new kind of sentence goes into `ws_keeper_second_breach()`.

## How is the answer read?
- The tool `answer` has fields only (`ws_keeper_second_answer_tool()`): code, suitable, reason. `ws_ai_step()` hands them on as JSON, `ws_keeper_second_verdicts()` reads them. An answer in words is none.
- A code twice, a code nobody gave, or the added one missing, without yes or no, or suitable: all are held with "Its answer could not be relied on this time, so a person looks at this." and `turned` in `second_seen`. A change without a clear answer of its own is held alone.
- A reason that names a code is not shown.
- The flow box's "Second pair of eyes" still answers in lines (`ws_assist_second_verdicts()`).

## What is it told whatever the run read?
- The rules on a text that speaks to its checker or gives an order stand in every call; the first came with quotes alone before.
- The longer names and descriptions the site's own tools showed the run (`shown_names` in the config, `site_keeper_second_names.php`): four words or more, 300 characters each and 4,000 together, the longest first, marked as data. Those of a tool that reads a customer's or a visitor's words are not kept. They do not count against the quotes' limit.

## What does it cost, and was it tried?
- Counted in characters (confirmed 1, 2026-12-28): about 1,700 a call for the added text of an article, 900 for the fields of the tool and the rules, so some 650 tokens at four characters each; the names up to 4,000 characters more.
- Sandbox, a stand-in for the model that thinks nothing (confirmed 1, 2026-12-28): a fair answer lets the change through; yes to all, the added text left out and an answer in words each hold it. How often a real model is turned was not measured.

Tests: `tests/site_keeper_second_control_test.php`, `tests/site_keeper_second_names_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-second-facts.md
