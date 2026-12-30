---
name: site-keeper-publish-day
description: The number of articles a duty of the Site keeper publishes by itself in a day (publish_day): no ceiling, starts at 1, how it is stored, what an unreadable or a too large number does
---

## Is there a ceiling?
- No. Owner (2026-12-30), `workflow/decisions-made-product-473.md`: the person writes the number they want at the step "Permission" ("How many I publish by myself in a day"). It starts at 1 and stays 1 until they change it. Until then 20 was the most, whatever was written.

## What does a number nobody can read count as?
- 1: a missing, zero, negative, broken or unreadable one (`ws_keeper_publish_day()`), stored or sent, so a fault costs one article. One not sent at all leaves the duty's number as it stood (`ws_keeper_plan_figures()`).

## How large may it be?
- It lies in the JSON of `ws_site_keepers.permission` (mediumtext), so no column limits it; PHP's whole number does (9223372036854775807).
- A larger one is refused with "{var:1} is too large." and nothing is allowed (`ws_keeper_publish_day_large()`): never cut, never wrapped.
- The screen sends the text as it was written: a JavaScript number is rounded over 2^53, and a JSON number over PHP's limit arrives as a float whose `(int)` is another number.

## What if the duty's words name another number?
- The box holds. The words never write it and are never compared with it: a fixed line under the box says "Whatever the duty's words say, this number holds."
- The screen says the number once, in the box: the question tells the assistant not to write a daily number into "What I do" (`site_keeper_plan_ask.php`). A summary written before that keeps its number until the duty is read again; an assistant that writes one all the same is not corrected.

Tests: `tests/site_keeper_plan_stands_test.php`, `tests/site_keeper_publish_test.php`, `tests/site_keeper_allow_test.php`.

Related: docs/memory/workspace/site-keeper-publish.md, docs/memory/workspace/site-keeper-after-web-count.md
