---
name: decisions-made-schema-115
description: Decisions made, schema part 115 (2026-12-25, owner polls 514, 515, 516): a line keeps its proof mark, a receipt gets a number from the series, no table for why a contact is in a group
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-114.md`.

## Does an order line keep the proof mark it was sold with? (owner, 2026-12-25, agent channel poll 514, message 8088)
- Before, in the plan: a line waited while its product was marked today. A shop that marked a product it had sold for years saw every old order of it, shipped ones too, under "Waiting for proof approval", and taking the mark off let the open orders go.
- Asked with two choices: the line keeps the mark; no column, and lines whose goods have left are left out. Owner: "Evet, satırda saklansın".
- `order_items.proof_required` TINYINT UNSIGNED NOT NULL DEFAULT 0, in the step of PF1 (`commerce/order-line-proofs.md`), written when the order completes from the product's mark of that moment. No data step: lines from before stay 0 and never wait.
- Architect: the marketplace import marks its lines when the order is first written, in the line's own INSERT where it can; an order already sent is not marked.

## Does a collection or payment receipt get a real number? (owner, 2026-12-25, poll 515, message 8093)
- Before: a receipt had no number. `erp_cash_transactions` held only its row's id, which has holes because transfers between tills share the table; `erp_document_series.doc_kind` knew `collection` and `payment`, and nothing used them.
- Asked with two choices: a number from the series; the row's id. Owner: "Evet, seriden numara".
- `erp_cash_transactions.series` VARCHAR(10), `issue_year` SMALLINT UNSIGNED, `full_number` VARCHAR(32), all NOT NULL with an empty default, typed as `erp_invoices` types them. No fourth column and no index: the count lives in `erp_document_series.last_number`.
- The number comes from `erp_next_number()` inside the transaction that writes the receipt, with a letter of its own after the invoice series, in the site's number style.
- Only a receipt takes a number: never a transfer between tills (`transfer_pair_id`), never a row that is no document.
- Receipts from before the step stay without a number; their paper says the date and the way of paying. A cancelled receipt keeps its number and its paper says cancelled.
- The number stands on the receipt's paper, PDF and mail, the till's list and CSV, the account statement's line, and the API and MCP reading of a cash transaction.

## Is it stored why a contact is in a contact group? (owner, 2026-12-25, poll 516, message 8108)
- Before and after: `contacts_contact_groups_xref` holds the contact, the group and a `source` that only the rules write; it names no order, and a contact already in a group gets no second row.
- Asked with two choices: a table with one row for each reason, the membership ending with its last reason; no schema, staff are told and press a button. Owner: "Hayır, uyarı yeter".
- No table and no plan. The software takes nobody out of a contact group; what staff are told stands in `decisions-made-product-361.md`.
