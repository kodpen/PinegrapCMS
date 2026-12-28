---
name: workspace-flows-assist-page-refusal
description: What a flow's assistant job with "Page design" alone is told when it asks read_record for a page: the refusal leads to read_page, when it does and when the old words stay
---

## Why did a box with "Page design" alone often end with nothing?
- `read_record` of a page is held by page information and page text, `read_page` by `page_design`. With the first two Off the job was told "Leave it and go on", and about half of the runs stopped there though they might change that very page (#22372).

## What is the job told now?
- `ws_assist_refused_told()` (`includes/workspace/assist_jobs.php`; it loads `assist_design.php` itself, as a refusal can come before `ws_assist_tool_run()` does) gives the words of every refusal of `ws_assist_tool_run()`. For `read_record` of a page it says that the page is read with `read_page`, with its id.
- It names `load_tools` too: the first step may lack the page tools, as "sayfasının tasarımında" is no word of the group `design` (`ws_assist_reading_groups()`). The Site keeper has no `load_tools` and is not told of it.
- It leaves out "Outside the job's permission": the job's rules say to leave a record so refused.

## When do the old words stay?
- Where the gate `read_page` asks is off for that page, or `ws_assist_design_tools()` gives the job none: the area is Off, the person is no designer, the site has no page tools.
- In a review by the second pair of eyes, which reads the proposals' records alone.
- For every other tool, kind of record and refused change.
- What is refused and what is logged (`refused`, the Site keeper's `not_done`) did not change.

## What of a page outside the folder the box is narrowed to?
- Narrow holds changes, not reading (`ws_assist_gate_answer()`): `read_page` reads that page, so it is named; a change of its design is refused by the page tool.

Tests: `tests/workspace_assist_page_refusal_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-page-design.md, docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-reading.md
