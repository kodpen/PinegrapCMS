---
name: erp-make-hunt
description: Bug hunt of the ERP's makes (2026-12-31), as a small producer uses them, over the panel, the API, MCP and an assistant's card: what was fixed, what read right, what was left
module: erp_make_list
---

## What does the hunt walk?
- A small producer who makes soap from six materials: parts of a unit, a double press, a material that is short, an undo after a sale, a closed period, two locations; the panel, the API, MCP and the assistant's card held against one another.

## What was fixed? (#23887)
- The card merged two equal lines into one: "79 x 24" twice used 24 instead of being refused as the panel and the API do. The lists of `erp_make` are marked `'each'` in `ws_change_value()`, which keeps every entry.
- A list sent as one text broke at a decimal comma: "76 x 1,5" was read as one of 76 and one of product 5. In an `'each'` field a comma before a digit ends no entry.
- The card did not name the materials without a cost, which the form's result and the API's dry run (`uncosted`) do: `ws_erp_make_create_warning()`.
- A make undone on a card after a sale did not say that the stock no longer held all the pieces: now on the card and in the answer, in the words of the make's screen.
- The New make form that came back refused, or filled by "Enter it again", showed no code: sizes with one name could not be told apart. Its rows carry `data-erp-sku`.

## What was tried and read right?
- 600 random makes, about half undone (MariaDB 10.11): the cost of what went in is the cost of what came out, the counts and the average cost agree with a sum by hand, an undo gives back count and average, save for the known limits of `erp-make-ledger.md` (confirmed 1, 2026-12-31).
- The same make over the four doors: the same cost, shares and refusals (short, half a counted unit, a future date, a locked day, an unknown product, no weight).
- A double press saves one make; an `Idempotency-Key` sent again gives the first answer; a second undo is refused.
- A make with yesterday's date, a refused form (keeps every value), a decimal comma, 1,440 px light and 390 px dark.
- Two locations: goods leave and enter the default one only, and the refusal names it.

## What was left?
- The product search of the form shows the stock of all locations, the refusal counts the default one; the result under the lists says so while typing.
- After the default location is changed, an undo takes the made goods from the new one and says how many were not there, as a purchase's cancel does.
- A channel's card shows none of the `warnings` an apply answers with, so the orders that waited for the made goods are not named there (issue #23901).
- On MySQL 8.4 and 5.7 a make and its undo over the API read right (2027-01-01, `data/december-on-mysql-hunt.md`).
- Not tried: the read-only right. The yen as base currency and 200 products (refused above it, both sides counted): `commerce/shop-new-year-untried-hunt.md`. Materials bought in euros and orders that wait were walked by `commerce/chocolate-maker-hunt.md`, not again here.

Tests: `tests/workspace_change_erp_make_test.php`, `tests/erp_make_screens_test.php`. Related: docs/memory/erp/erp-make-rules.md, docs/memory/erp/erp-make-api.md, docs/memory/erp/erp-make-screens.md
