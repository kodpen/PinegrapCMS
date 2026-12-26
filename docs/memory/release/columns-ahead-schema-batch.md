---
name: columns-ahead-schema-batch
description: Tables and columns 2026.11.0 adds in one PR (#21213) before the jobs that read them: poll, reader's PR, what stayed with the job; a column nothing reads leaves before the release
---

## Which tables and columns came before their readers?
| Table and column | Approved | Reader |
|---|---|---|
| `erp_account_transactions.held_deposit` | poll 495 | #20387 |
| `erp_settlements.changed_on`, unique `uniq_pair_day` for `uniq_pair` | poll 480 | #20511 |
| `erp_cash_transactions.series`, `issue_year`, `full_number` | poll 515 | #20584 |
| `erp_invoice_items.unit_price_fine`, `erp_account_prices.price_fine`; `erp_product_costs.avg_cost_fine`, `last_cost_fine`, `erp_stock_moves.unit_cost_fine` | polls 512; 513 | #20596 |
| `erp_cash_accounts.swift_code`, `routing_code` | poll 517 | #20607 |
| `on_behalf` on `erp_invoice_items`, `products`, `erp_expenses`, `erp_expense_categories` | poll 518 | #20636 |
| `products.maximum_quantity_scope`, `maximum_quantity_days` | poll 521 | #20642 |
| table `calendar_event_products`; `calendar_events.reservations_close_minutes` | polls 503, 508 | #20779 |
| tables `order_withdrawals`, `order_withdrawal_items`; `order_returns.withdrawal_id`; `products.withdrawal_exempt` | poll 492 | #20780 |
| table `email_confirmations` | poll 527 | #20801 |
| `order_return_items.exchange_product_id`; `order_returns.exchange_order_id`; `orders.follows_order_id` (indexed), `follows_kind` | poll 496 | #20823 and the plan's next steps |
| `orders.key_code` | poll 530 | #20851 |
| `forms.made_by_order_item_id` (indexed) | poll 494 | #20878 |
| `orders.tax_number`, `tax_office` | poll 484 | #20880 |
| table `erp_invoice_tax_parts` | poll 540 | #20906 |
| `ws_agents.hourly_max` | architect, `decisions-made-schema-121.md` | #21106 |
| `order_items.tax_reason` | poll 545 | #21157 |
| table `order_refund_attempts` | poll 501 | #21172 |
| `product_attribute_options.meaning_value` | poll 548 | branch `feature/attribute-option-meaning-value` |
| table `order_return_item_parts`; its `kept_amount`; `order_item_components.unit_price` | polls 552; 553 | the return of a set by its parts |
| table `ws_time_rates` | poll 558 | the stored hourly rate of tracked time |
| tables `booking_resources`, `booking_service_resources`, `booking_resource_uses` (their own PR, #21360) | poll 479 | the rooms and devices of bookings |

## What does a job do when it lands?
- It drops its own step, its `baseline.sql` lines and its entry in `install/index.php`, all here already, and takes its row out of this table. Its note stays in `left-out-install-notes.md` for the last step before the version is cut.
- A new table's place in the erasure, the export and the retention comes with the job that writes the first row.
- `orders.tax_number`: the orders already there are filled by #20880's own step; until then the column is empty and the card is read.

## What happens to a column nothing reads when the version is cut?
- It leaves the steps, the `CREATE TABLE` and `baseline.sql` before the release (`columns-ahead-of-their-readers.md`).

## Does the wider unique key of erp_settlements change today's rule?
- No. The one INSERT (`includes/erp/settlement.php`) does not name `changed_on`, so every row has the zero day and one pair of invoice and movement stays one row; the ON DUPLICATE KEY UPDATE still meets it.

Tests: `tests/approved_columns_steps_test.php`.

Related: docs/memory/release/left-out-install-notes.md, docs/memory/release/columns-ahead-of-their-readers.md
