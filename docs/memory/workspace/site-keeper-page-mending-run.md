---
name: site-keeper-page-mending-run
description: A run of the duty "Mend the pages": what read_stuck_pages tells, why only words of the page's own design, how a cause is named, where "Not verified" is kept
---

## What is the assistant told?
- `read_stuck_pages`, a reading tool of the area `page_design`, given to a job of this duty alone (`ws_mend_job_duty()`): the page of the run, its elements with page views and shares, the causes. It takes nothing.
- A label and an address come from a visitor's browser. Only what stands in the page's own saved design is told (`ws_mend_own()`): the page's tree, its form's labels, and its components only for a run that waits for a person anyway (`site-keeper-unsigned-words.md`). The rest is left out and counted (`left_out`). So nobody outside writes a word the assistant reads, and the run is not marked as one that knows words from outside, which would hold every mend back (`job-outside-words-mark.md`).
- A page without a design is left out for the same reason; the page tools could not mend it.
- An element's name is `ws_mend_key()` of the counted element, for the notebook and the look back.

## How is a cause named?
- `name_stuck_cause {element, cause, seen}`, of this duty's job alone: only an element `read_stuck_pages` gave in this run (kept in the job's config, `mend`), once each, and only after the run opened its page. A cause without what was seen for it counts as "Not verified".
- The line of the run's record (kind `cause`) and the one in the notebook are the site's, by what it gave the run, not the assistant's words but for `seen`.

## Where is "Not verified" kept?
- One line of the duty's page of the notebook, its matter `stuck <element> <share in tenths of a percent>`; a newer one takes the older one's place. `read_stuck_pages` leaves the element out while its share is no more than a third higher. Taken out by a person or by the weekly cleaning, the element is only opened again.
- The summary counts them under "Not done": "No cause could be seen".

Tests: `tests/page_mending_test.php`. Tried on a sandbox with a job row made by hand (confirmed 1, 2026-12-28); no real assistant was asked.
Related: docs/memory/workspace/site-keeper-page-mending-mend.md, docs/memory/workspace/site-keeper-page-mending-rules.md, docs/memory/workspace/site-keeper-notebook.md
