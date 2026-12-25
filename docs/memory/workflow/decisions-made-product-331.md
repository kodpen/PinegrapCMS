---
name: decisions-made-product-331
description: Decisions made, product part 331 (2026-12-24): how the sales figures show a gift card's sale apart (poll 437): Gift cards sold and Net sales, goals, best sellers, what customers paid
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-330.md`.

## How do the sales figures show a gift card's sale? (owner, 2026-12-24, agent channel poll 437)
- Owner: "Kart harcanınca sayılsın" (`decisions-made-product-328.md`). The points the architect settled from it (#19678):
- The subtotal keeps its meaning in the Order Report and the API, so the total still adds up; both get Gift cards sold and Net sales (subtotal less discount less gift cards sold, without tax and shipping). The API's two fields are added, none is renamed or removed.
- Goals narrowed to products count without cards and say so; best sellers show cards apart, outside the ranking; Profit and loss names the period's sold cards in one row under Net sales.
- Figures of what customers paid (orders list, dashboard, sales map, customer value, audiences, visitor reports) stay, and say so where they stand beside a net figure.
- How it works: `commerce/gift-card-sales-apart.md`.

Related: docs/memory/workflow/decisions-made-product-328.md, docs/memory/erp/erp-profit-gift-card.md
