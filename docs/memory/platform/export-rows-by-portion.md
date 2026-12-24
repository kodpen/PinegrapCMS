---
name: export-rows-by-portion
description: Contacts, Products, Gift Cards, Key Codes and ERP exports read their rows a portion at a time, in the order of the file; which reader they share and what the measured sizes are
---

## How does a large export stay inside the memory limit?
- The ids of the filtered rows are read first, in the order of the file; the rows are then read by id, one portion at a time, and written before the next portion is read. The file is the same byte for byte as one written from a single read.

Related: docs/memory/platform/export-file-whole.md, docs/memory/commerce/orders-export-portions.md
