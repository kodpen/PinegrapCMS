---
name: waf-html-entities
description: rce-shell reads an HTML entity in a rich text as its character (waf_entity_copies()), so "name &amp; id" is not refused; which entities stay separators
---

## How does a rule read an HTML entity?
- `rce-shell` alone (`'entities' => true`) reads `waf_entity_copies()`: each well-formed entity stands, decoded once, as its character. A rich text's `&amp;` or `&oslash;` before a short word was refused, as the semicolon that ends it read as a separator (#22633).
- Separators still: two ampersands in a row, an entity for a semicolon, a bar, a backtick, a dollar sign or a line feed, and the semicolon of an entity that is not well formed or names no character.
- Old against new, 18,068 scans of the corpus' probes, raw and with entities (2026-12-28): 772 matches of the old rule alone, each at an entity's own closing semicolon.
- Every other rule reads the text as it was sent.

Related: docs/memory/waf/waf-signature-honest-corpus.md
