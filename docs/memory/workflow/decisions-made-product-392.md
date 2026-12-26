---
name: decisions-made-product-392
description: Decisions made, product part 392 (2026-12-26, owner): the shop ties each option of a gender or age group attribute to the fixed value that leaves the shop
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-391.md`.

## How do gender and age group reach Google? (owner, 2026-12-26, agent channel poll 548, message 8934)
- Asked: "Cinsiyet ve yaş grubu Google'a nasıl gitsin?". Owner: "Mağaza her seçeneği eşler".
- Before: an option went out only when its label was Google's own English word, so a shop whose options read "Erkek", "Kadın", "Çocuk" sent no gender and no age group, and no screen said so.
- Looked up (2026-12-26, Google Merchant Center Help): gender takes `male`, `female`, `unisex`, in English alone; age group takes `newborn`, `infant`, `toddler`, `kids`, `adult`.
- Rule: on Edit Product Attribute, when the attribute's meaning is gender or age group, each option has a select with the fixed values of that meaning and "Not sent". One line under the options names those tied to none.
- The choices refused: a list of words in the shipped languages alone (a spelling or a language outside the list still sends nothing); only Google's own word, as before.

## What did the architect add? (2026-12-26)
- A new option's select fills itself from a list of known words (whole label, letter case aside); the list is only the prefill and the shop corrects it.
- An option tied to nothing falls back to its label when that is Google's own word, so no shop changes by the update.
- The value is read by the one reader of what an option means (`includes/fn/product_attribute_meanings.php`) for the feeds, the push and the product page's structured data; written by the options' one function for all four writers; the API, the MCP tools, the Workspace's change kind, both duplicates and the importers carry it.
- The column: `workflow/decisions-made-schema-123.md`.
- A size with a decimal comma: a label that holds one comma alone, with a digit on each side, goes out with a full stop ("42,5" as "42.5"); every other comma as before. Only what leaves the shop changes, never the label.

Related: docs/memory/workflow/decisions-made-schema-123.md, docs/memory/plans/product-attribute-kinds-rules.md
