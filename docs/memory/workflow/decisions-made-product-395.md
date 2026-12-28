---
name: decisions-made-product-395
description: Decisions made, product part 395 (2026-12-26, architect): a form's commercial mail at the confirmation press, which survey rows hold their score back, the Tax Report's note, a set's page
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-394.md`.

## When does a double opt-in form's commercial "form submitted" mail go? (architect, 2026-12-26)
- Once, at the confirmation press, after the general opt-in was written: the press is the yes (`decisions-made-product-330.md`), and at the send no yes stands. Before, it never went.
- Only for a submission whose own send would have started campaigns, sent within the link's life before the press. One mail for one submission and profile, judged by the campaign that was made. The profile's delay counts from the press; a transactional profile goes at the send as before.

## Which rows of Survey Results hold their score back? (architect, 2026-12-26)
- A set of answers, a row of any grouping or the Total, holds its score back when all of it belongs to one person the Staff tab holds back, or when the figures shown beside it would let that score be reckoned (then the next smallest row, or the Total). The screen, the Excel file and the API read one function.
- An answer with no staff member belongs to nobody. A row with the answers of two held-back people shows, as the Total does. Left as they are: two periods compared, and the Comments list.

## What does the Tax Report say of orders without named taxes? (architect, 2026-12-26)
- Their "Tax in shipping and charges" is counted with today's setting, so a past period can change with it: the page and the Excel file say so in one line with the number of such orders. A tax part without a name reads "Other tax" everywhere.

## Which other calls of the day stand elsewhere?
- A set's page and a returned set: `decisions-made-schema-125.md`. The firewall's scan of a region somebody was given is written to `waf/` by the change that builds it.

Related: docs/memory/core/form-double-opt-in.md, docs/memory/platform/feedback-report.md
