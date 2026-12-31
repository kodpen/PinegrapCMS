---
name: designer-publish-check-queue
description: How many pages the Publish check asks the server about at once (four), what a waiting page shows, and what a page shows whose check got no answer (503, 403, network)
module: publish_weight
---

## How many pages are checked at once?
- Architect (2026-12-31): at most four. The others wait in a queue and start in the order they were asked for, each as soon as one of the four has its answer. Before, every page's requests went out together: a design with about 40 changed pages got 503 from a shared server, then 403 for minutes, and the editor's session was lost.

- `PgPublishQueue.make(4)` (`assets/js/pg_publish_queue.js`, pure), shared by the sheet, "Check for issues" and the card over the canvas; two requests a page, so eight at the most. A 69-page design: 126 requests, never more than 8 at once (sandbox, 2026-12-31).

## What does a waiting page show, and what ends its turn?
- "Waiting" with a clock, then "Checking…"; each answer redraws its own row only, so the list keeps its place. The foot counts both.
- At its turn a page is asked for only when somebody still wants it (`opts.wanted`): unticked, or the sheet closed, it is passed over. Shown again, the sheet asks for what is left (`resume()`).
- A page changed while its check runs is checked again (at most three runs); an old answer is never written. A request without an answer for 90 seconds counts as none and gives its place back.

## What does a page show whose check got no answer?
- Architect (2026-12-31): a check without an answer is not clean. The page says that it could not be checked and offers the check again; it blocks nothing.
- The row: amber "Could not be checked" and "Check again" in the place of green "Ready to publish", beside "{n} suggestions" or "{n} blocking" when the other checks found some. The foot: "{n} pages could not be checked" with one "Check again" for all. Such an answer is not kept: opening the sheet again asks again.
- Before #23791 it said "Ready to publish" and only the suggestions view named the failed group.

## And when the draft did not render?
- The server answered, but could not draw the page: "The draft did not render", quiet grey, without "Check again". In a new template's design this is every e-mail page and every page of one record while the site has no such record (13 of 69), so it is no fault of the editor's.

## Does the site's firewall refuse these requests?
- No: it does not count a signed-in panel account's requests (`waf_user_is_staff()`), tried with a burst on a sandbox, and its limits answer 429, never 403. A 403 in such a burst comes from the hosting server's own protection or an address on the site's block list.

Tests: `tests/designer_publish_queue_test.php`, `designer_publish_check_test.php`, `designer_publish_sheet_test.php`.
