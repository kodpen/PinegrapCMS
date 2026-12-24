---
name: erp-next-number-typed
description: "The Next invoice number box in Site Settings › Accounting › Documents: a firm moving in mid-year keeps its own invoice numbers; when it locks, what it refuses, a first invoice at the same moment"
---

## How does a firm that moves in go on with its own invoice numbers?
- Owner (2026-12-24): the next invoice number can be typed (poll 430). Reason: a firm that changes to Pinegrap in the middle of a year must not start again at 1.
- Site Settings › Accounting › Documents, "Next invoice number" beside Invoice series: open until the series has issued its first invoice of the year (ever, with continuous numbers), then read only with the reason under it.
- No column holds it: number N opens the `erp_document_series` row with `last_number` = N - 1, and `erp_next_number()` stays the only place that counts.

Related: docs/memory/erp/erp-document-numbering.md, docs/memory/erp/erp-start-mid-year-hunt.md
