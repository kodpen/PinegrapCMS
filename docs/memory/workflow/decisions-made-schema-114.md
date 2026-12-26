---
name: decisions-made-schema-114
description: Decisions made, schema part 114 (2026-12-25, owner polls 512 and 513): five columns for a unit price and a stock cost finer than a hundredth in the ERP; the index of poll 499 is not added
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-113.md`.

## May an ERP unit price be finer than a hundredth? (owner, 2026-12-25, agent channel poll 512, message 8009)
- Before: every price was whole hundredths; 0.085 was read as 85.00, then refused (#20461).
- Asked with three choices: on ERP lines and account prices; in the shop too; as today. Owner: "Evet, ERP satırlarında".
- `erp_invoice_items.unit_price_fine` and `erp_account_prices.price_fine`, BIGINT NOT NULL DEFAULT 0: the whole price in millionths when it is finer than a hundredth, else 0. `unit_price` and `price` keep the price rounded to hundredths, so a reader not yet taught is at most half a hundredth off.
- Totals, tax and the ledger stay in hundredths. Quotes, purchase orders and templates keep the price in `line_data`: no column.
- Architect: millionths, so that a later, finer limit needs no second step; typed with at most four decimals, as the poll said.

## Is the cost of stock kept fine too? (owner, 2026-12-25, poll 513, message 8017)
- Before: the average and the last cost were whole hundredths; a screw bought at 0.0085 was costed at 0.01 and 10,000 of them were worth 100.00, not 85.00.
- Asked with two choices: cost kept fine, or a warning alone. Owner: "Evet, maliyet de ince".
- `erp_product_costs.avg_cost_fine` and `last_cost_fine`, `erp_stock_moves.unit_cost_fine`, BIGINT NOT NULL DEFAULT 0, in millionths, read as the two above.
- All five columns are one step of `plans/erp-fine-unit-prices.md`. No data step: older rows read as before.

## Was the index of poll 499 added? (2026-12-25, #20510)
- No: the owner's condition did not hold. The Submitted Forms list with 100,000 submissions and 100,000 requests went from 29 to 6 ms on MariaDB 10.11 and from 96 to 57 ms on MySQL 8.0, where it takes about 24 ms with no "Answered" column at all.
- The index also slowed the count of older submissions by about 150 ms. The figures stand in the memory file of #20510. This settles the entry in `decisions-made-schema-113.md`.
