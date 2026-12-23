---
name: cart-hundred-lines
description: Why a classic cart of a hundred lines with product forms was slow (2026-12-23 sandbox measure): what repeated per line, the reads and writes done once, figures before and after
---

## What made a cart of a hundred lines slow?
- Only the product forms. 100 lines with a form of four fields, three units each: 3.6 s a load, 4.4 MB. The same lines without forms: 0.16 s. One line: 0.11 to 0.17 s.
- Four fifths of it was `liveform::prepare()`: it searched the whole page again for every field, so the time grew with fields times page size.
- The rest was queries: the fields of a product, their options and the saved answers of each unit were read one line at a time, 500 queries a load.

## Is the designed Cart widget slow too?
- No: 0.2 s for the same 100 lines with forms, 0.08 s without. It never calls `prepare()`.

Related: docs/memory/commerce/order-hundred-lines-hunt.md
