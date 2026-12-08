---
name: bug-hunt-areas-assist-upkeep
description: Bug hunt of the assistant's site upkeep (assist-upkeep, comment and redirect kinds): five faults fixed, one issue opened, what read clean, what was left
---

## What was the area?
- Given by the coordinator on 2026-12-08: `includes/workspace/assist_upkeep.php` and `tests/workspace_flow_assist_upkeep_test.php`; `assist_areas.php`, `assist_diff.php`, `assist_list.php`, `assist_card.php` only read. Its script is the "Which records" field of `assets/js/workspace_flow.js`, held by an open PR.

## What did it fix? (tests in `workspace_flow_assist_upkeep_test.php`)
- A person with page rights but no folder they may edit got "Query failed." when the box listed its sources: the SEO source's condition was built as `page.0 = 1`. `ws_assist_up_folders_sql()` builds both folder conditions.
- Publishing a comment through an assistant's change mailed nobody: the watcher setting was read from the comment row, where it is not (a page column), and the form submitter's mail was missing. The record now carries `__watcher_page` and `__submitter_page`; `ws_assist_up_publish_mails()` decides as `api_comments_update()` does.
- A redirect was written even when a page, a file or another short link had taken the address since it was logged (the Short Links screen refuses that name). `ws_assist_up_check()` asks `check_name_availability()`, its own link left out: "A page, a file or a short link has this address now."
- Moving a redirect to another page inserted a second short link of the same name. `ws_assist_up_redirect_step()`: another page updates the link it has, 0 deletes it.
- A comment's title cut its words at a lone "<" ("I <3 this mug" read "I"): `ws_assist_up_comment_title()` drops only what reads as a tag; a comment is plain text.

## Which issue was opened?
- #14365: the "Asked for at least N times" chip on the canvas always shows the default 5 (`chipText()` in `workspace_flow.js`, the template in `flows.php`), both files held by open PRs.

## What read clean?
- The kinds and areas, rights (`ws_assist_up_allowed_decision()`), the reply step and its undo (a stale record is refused by the undo's record check), a question's answer write, the filters' SQL, the 404 source's condition, the SEO problems, the card and drawer words.

## What was left?
- A logged address holding "*" would become a pattern short link: rare (a bot's address), left without a failing case.
- The Unanswered filter also lists replies staff wrote (replies are threads, visitors reply to replies too); which replies count as answered is a product question, not asked.
- The drawer's tab of a redirect's undo reads "/path → " with nothing after the arrow: cosmetic.
