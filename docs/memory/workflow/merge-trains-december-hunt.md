---
name: merge-trains-december-hunt
description: Hunt of 2026-12-28 on what the merge trains of 26-28 December joined: how 767 landed PRs were compared with development for lines lost, doubled or back at a seam, what read clean, no fault
---

## What came of it?
- No fault. 767 PRs landed from 2026-12-26 to `f796f9e17d` (2026-12-28), about 317,600 added and 43,400 removed lines: every line lost at a merge had been replaced on purpose, in the merge or by the later PR.
- Each PR joins `development` in its own branch before the label, so most conflicts were settled there, with the tests run after: 1,182 merges in all, 263 of them with lines dropped or written by hand.

## How is a stretch of merge trains compared cheaply?
- In a clone of its own, outside the working checkout: `git clone --filter=blob:none --no-checkout`, then fetch the missing blobs of the stretch at once. One blob at a time, a `git log -S` over the whole tree takes minutes; give it a path. `git config gc.auto 0` there.
- The sharpest list first: a line added by a non-merge commit, removed by no non-merge commit, absent today. Only a merge can have dropped it. 257,172 lines gave 620, in 353 groups.
- For each, the words the nearest line of today lacks: 223 lines were left, most of them one renamed function.
- `git show --remerge-diff <merge>` shows how a conflict was settled. A name that is gone: `grep` it in those files, then read what stands in its place.
- The other direction: a line a PR removed that stands today. 68 lines, most of them common ones (`return true;`); a whole function that is back was put back by a later PR's own commit (`git log -S'<line>' -- <file>`).
- "Gone later" (9,461 lines) is the noisy list: read it only for calls and constants that are nowhere in the file.
- Then the trees as they are: calls against the changed signatures, a key or a `case` twice in one array or switch, migration steps defined, called and labelled once, `get_tables()`, and the checks under `tools/`.

## What looks like a loss and is none?
- A function gone with its callers: the other side had one rule for the same question. Read whether the rule holds in the new place, not whether the name does.
- A check moved out of a screen into `includes/fn/` (`order_checks.php`, `erp_waybill_list.php`, `checkout_contact.php`), or a migration step folded into its neighbour before it landed (`orders.return_paid` in 11.0.430).
- A part its author took out to land in a PR of its own: four routes of the site keeper's agent and their test file left #22298 and are the whole of #22679. Look at the plan's open PRs first.
- A pattern `function name(` misses `function &name(`.

## What read clean?
- The lists each side added to: change kinds, report names, routes, address lists of `waf.php`, retention rules, the site keeper's tools and stops, the printed lists, language shards.
- Who may read what an assistant answers (`answer_readers.php`, `record_ai.php`, `ai_images.php`, `outside_words.php`), and a refusal of marketing mail under an old key (`form_gives.php`).
- Memory: fifteen files whose lines were settled by hand still hold their rules.

## What was left?
- `'return_paid'` stands twice in one list of `workspace/ai_money.php`; it does nothing.
- Two PRs that change different files and disagree leave no trace in any of these lists: only the tests see that.

Related: docs/memory/workflow/merge-train.md, docs/memory/workflow/merge-review.md, docs/memory/workflow/bug-hunt.md
