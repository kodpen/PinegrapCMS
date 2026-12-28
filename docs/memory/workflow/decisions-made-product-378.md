---
name: decisions-made-product-378
description: Decisions made, product part 378 (2026-12-25, owner polls 529, 530, 531): the withdrawal mark read from the product, a cancelled order frees its one-use code, no shipping method name kept
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-377.md`.

## Is the "no right of withdrawal" mark copied to the order line? (owner, 2026-12-25, agent channel poll 529, message 8413)
- Asked for step WD1 of `commerce/withdrawal-online.md` with two choices: a column on the order line, written when the order is placed; the product's mark of today. Owner: "Hayır, ürünün bugünkü işareti geçerli". No column.
- A line's right of withdrawal is read from the product's mark at the moment it is asked, for placed orders too.
- Architect: Edit Product says, when the tick changes on a product that has orders, that it also holds for orders already placed; the change is recorded as the product's other changes are. The lines of a product deleted meanwhile keep the right.

## What happens to a one-use code when its order is cancelled? (owner, 2026-12-25, agent channel poll 530, message 8432)
- Before (#20753): a cancelled order left the customer's one-use key code used up and did not name the code, while an offer's own usage limit gave its use back.
- Asked with three choices: cancelling frees it; a tick in the cancel box; it stays used and is named. Owner: "İptal kodu serbest bıraksın".
- Cancelling an order frees its code and restoring the order uses it again; the same when the customer cancels. A code whose last day has passed stays as it is. View Order shows staff the code. The column: `decisions-made-schema-119.md`.
- Architect: a restore whose code another order used meanwhile goes through, the code stays with the later order and a notice says so. One function frees and takes, under the cancellation's own lock. An order copy does not carry the code; older orders are not guessed from the offer code.

## Does an order keep its shipping method's name? (owner, 2026-12-25, agent channel poll 531, message 8433)
- Before (#20756): a shipping method given another name shows that name on every old order and its papers, since the order's address keeps the method's id and code alone.
- Asked with two choices: the name kept at the sale in a new column; it stays and the screen says so. Owner: "Kalsın, ekran uyarsın". No column.
- Edit Shipping Method says, when the name of a method that orders use is changed, that old orders and their papers show the new name too, and that a new carrier gets a method of its own.

Related: docs/memory/workflow/decisions-made-schema-119.md, docs/memory/commerce/withdrawal-online.md, docs/memory/workflow/decisions-made-product-377.md
