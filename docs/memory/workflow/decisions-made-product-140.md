---
name: decisions-made-product-140
description: Decisions made, product part 140 (2026-12-02): the Orders list opens on every order type, counter sales included; the Order Type filter stays and still narrows the list to one
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-139.md`.

## Does the Orders list open on online orders only? (owner, 2026-12-02, agent channel poll 21, message 339)
- Before: `view_orders.php` put Order Type `online` (site and marketplace orders) into the session when it held none. A counter sale (`orders.type = 'local'`), even one made with the list's own "Add order" button, was not listed until the filter was set to all types: the list said "No record found".
- How it came up: the architect's third tour of dev.pinegrap.com on 2026-12-02, a counter sale made from the list.
- The question, with what it leaves alone: whether the list opens on every type; the filter itself not changed.
- Owner: "Evet, tüm türlerle açılsın".
- Decided: with no Order Type in the session the Orders list shows every type (`any`). Whoever picks one type sees only that, as before.
- Not changed: the Status the list opens on ("Complete or Exported") and its period; links that name a type themselves (the dashboard's pass `type=any`); the reports and the sales watch, which count their own types.
- Running sites: nothing stored changes; a session that already holds a type keeps it until the list is reset.
- Plan: `plans/shop-desk-first-use.md`, step OL1.

Related: docs/memory/workflow/decisions-made-product-139.md, docs/memory/plans/shop-desk-first-use.md, docs/memory/ui/dashboard-list-links.md
