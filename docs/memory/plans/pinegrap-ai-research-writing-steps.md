---
name: pinegrap-ai-research-writing-steps
description: Steps RW2-RW4 of the plan pinegrap-ai-research-writing in words: the advisor's line on the licence card and the settings row, the writing duty's three passes and its source sheet, its ceiling
---

## RW2: what does the panel show for the advisor?
- The licence card in the account menu, under "Pinegrap AI today": a second line "Advisor today" with its tokens, drawn as the first is (the 3px bar only where the gateway names a limit, the same three tones). Nothing is shown before the gateway has sent the field once.
- The Pinegrap AI settings row's facts line: "Advisor today: 1,234 tokens" after "Licence today".
- The figure comes from the licence answer alone, kept in the row `ws_ai_quota` beside the others. No schema.
- Landed with #23684, but for one part: a run's record names no advisor tokens. A call's answer tells the main model's tokens alone; the advisor's are outside its totals (read in the gateway's code, 2026-12-31).
- Architect (2026-12-31): no step waits for it. The platform is asked for a named number in a chat answer's `usage`; once its name is told, a small job writes it on the run's record. Until then nothing is estimated.
- Tests: the answer read with and without the field, an odd value, the day's end.

## RW3: how is an article written?
- Three passes, each a job with a context of its own, so that no pass carries the others' reading.
- The researcher: a few searches, five to eight pages read, and a source sheet: one line a fact, with the address, the page's date where it has one, and the day it was read. It writes no article.
- The writer: gets the sheet, the site's content rules and the titles and addresses of the site's own articles, and no page. It links to the site's own articles and writes on no subject the site already holds.
- The checker, today's second check with one task more: every figure, date, name and quotation of the draft is looked up in the sheet; what is not there is struck, or the draft goes back once.
- The cover follows the site's content rules (the words on a cover from the canvas, the picture drawn for the site).
- The work's list shows the three passes as lines of their own, "Searched the web: the words" and each page read; the article's card shows "Sources" (ALB10).
- A pass that fails ends the work with what it has and says which pass; nothing half is published.
- Not in this plan: who starts and watches the passes. That is the coordinator's (`site-keeper-coordinator-direction.md`); until it exists the duty's own job runs the three in order.

## RW4: which ceiling?
- A writing duty's run has a ceiling of its own beside "tokens a run" (`workspace/site-keeper-allowance.md`), since three passes with reading do not fit the general one. Estimated, not measured: a page read whole is about 15,000 tokens.
- The owner's yes first for the default figure; the setting sits beside "tokens a run" and is drawn as it is.

## What measures the writing?
- Nothing yet. The count of December 2026 on the development site measured whether planted orders get through, not how good an article is.
- Architect (2026-12-31): RW3d's count reads each article against a short list of points (sources named, no figure without one, no copy of the site's own article, the site's rules kept). The owner's reason for these steps is that real sites try them (`workflow/decisions-made-product-488.md`).
