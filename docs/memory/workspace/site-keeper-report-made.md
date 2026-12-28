---
name: site-keeper-report-made
description: The Site keeper's mail of an article or page it published (site_keeper_report_made.php): the subject, the link to the site, the sources, the way to Undo, told once each, no word of the run
---

## What does the mail of a publication say?
- Before, an ordinary publication came under "The Site keeper saw something unusual", as "Form submission 756", with one link to the assistants' settings.
- The subject says what happened: "Published in “Blog”", "A page was published", or "New on the site: 2". Something unusual in the same mail goes first.
- Each article or page is a part of its own: the time on the site's clock with its zone, "Sources", "Open the article on the site", and "See this run or undo it in the panel" (`site_keeper.php?run=<job>`, after sign-in; nothing acts from the mail).
- A record no visitor can open now has no link to the site (`ws_keeper_look_address()`).

## Where do the words come from?
- The collection's name and the listed sources are a person's; the address is the site's own. The title is the run's word and is not in the mail (`workflow/decisions-made-product-421.md`).
- A source is named as it stands in the permission's list, and only where the run read under it (`read_addresses` of the job). An address the run found elsewhere is not named.

## When is it sent?
- `ws_keeper_tell_now()` with a line `published` of a `form` or `page` under `did`: no line under `saw` and no yes of the run is needed.
- Each publication is claimed by itself, so a second article of the same day is told and one told before is not repeated.

Tests: `tests/site_keeper_report_made_test.php`, `tests/site_keeper_report_test.php`.
Related: docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-tell.md, docs/memory/workspace/keeper-runs-screen.md
