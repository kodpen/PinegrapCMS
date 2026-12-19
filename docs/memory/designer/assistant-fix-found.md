---
name: assistant-fix-found
description: The Assistant's "Fix what is found" (SA13): the Studio's findings and the site's own as one request, numbered F1…, each change naming its finding, the card's lines, a request for one screen size
module: designer_ai_fix
---

## What does the person press?
- The start row "Fix what is found" (`bi-bug`, `STARTS` key `found` in `designer_ai.js`). It writes a sentence into the box and shows the chip "The Studio's findings go with it" over it; nothing runs before Send. The chip's x, or emptying the box, leaves the findings out.
- With the canvas at a size of the bar (XS to XL) and scope Page or Selection the sentence names it ("…for the Tablet (MD) size only."); at Full width, or Whole design, no size: every size.

## What goes with the request?
- On Send the Studio gathers (`_sdAiFindings()`, bridge `findings()`): the Publish check's canvas audit (`validateTree()`, source `audit`) and the Accessibility view's faults (`PGA11yReader` over the canvas as the view reads it, part `accessview` loaded on demand, source `access`). A check that cannot run gives nothing.
- `ai_ask` gets `fix`, `findings_json` and `size` (bridge `size()`). `pg_design_ai_ask()` adds the site's own (`pg_design_ai_fix_site_findings()`): the SA7 check of the whole tab's tree (`check`, against an empty page so every problem counts), the design's contrast pairs under 4.5:1 from its variables file (`contrast`; none without one), the browser problems of the page's newest applied proposal (`browser`).
- Cleaned (`pg_design_ai_fix_clean()`: known source, text up to 200 characters, each once), ordered access, audit, check, contrast, browser and numbered F1… (`pg_design_ai_fix_number()`), at most 30 (`PG_DESIGN_AI_FIX_MAX`), the rest counted. Kept in the request's work file as `fix` (findings, more, size); no column.

## What does the assistant read?
- `pg_design_ai_work_brief()` adds `pg_design_ai_fix_brief()`: the findings in a data block `findings`, "one proposal for each page", each change giving the field `finding` (F2). Both Claude (the same brief) and Pinegrap AI read it.
- For Pinegrap AI the page tools of such a request take a `finding` property (`pg_design_ai_fix_tools()` in `pg_design_ai_tools()`); `pg_design_ai_tool_run()` copies it onto the operation. Claude puts `finding` on an operation itself. `finding` is a scalar field (`pg_design_ai_op_fields()`); a words-only change stays words-only with it.

## What does the card show?
- `pg_design_ai_proposal_create()` keeps `steps.fixes` (`pg_design_ai_fix_steps()`: the ids its operations name that the request gave, with source and text, and the size). `pg_design_ai_proposal_present()` gives `fixes`: "Fixes F2: Picture · no text", one line a finding, then "Only the Tablet (MD) size". `drawDetails()` draws them first among the card's lines.

## What does a size bind?
- The brief tells the size's own `@media` range (`pg_design_ai_fix_sizes()`, Bootstrap 5.3's breakpoints, XS `(max-width: 575.98px)` to XXL `(min-width: 1400px)`).
- `pg_design_ai_fix_size_refusal()` refuses the proposal (`design_op_invalid`) when an operation sets a style attribute or the page CSS changes outside the size's own `@media` blocks (`pg_design_ai_fix_css_outside($css, $media)`). Words, a picture's text and names stay for every size.
- Another condition's `@media` block is outside too: an XS request writing into `(min-width: 1400px)` is refused (bug hunt fix; before, every `@media` block was skipped). The own condition matches with case and white space aside.

## What is left?
- Board C1's "Check this page" with its two lists and "Fix what was found" under them: not built; the start row is the way in.
- The Publish check's SEO, links and weight findings (they need the server's seo_check run) are not gathered; only its canvas audit is.

Test: `tests/designer_ai_fix_test.php`.

Related: docs/memory/designer/studio-assistant-check.md, docs/memory/designer/studio-assistant-browser-result.md, docs/memory/designer/design-style-guide-model.md, docs/memory/designer/accessibility-reader.md
