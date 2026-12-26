---
name: decisions-made-schema-116
description: Decisions made, schema part 116 (2026-12-25, owner polls 517, 518, 519): a bank account without an IBAN, money paid on a customer's behalf, the columns of product attribute kinds
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-115.md`.

## How is a bank account without an IBAN kept? (owner, 2026-12-25, agent channel poll 517, message 8120)
- Before: the till's form took an IBAN only. A shop in Canada, the United States, Australia, New Zealand or India could not store its account, and a buyer paying by transfer saw none.
- Asked with two choices: two new fields; one box is enough. Owner: "Evet, iki yeni alan".
- `erp_cash_accounts.swift_code` VARCHAR(11) and `routing_code` VARCHAR(34), NOT NULL with an empty default. No column says whether a till's number is an IBAN: it is said per till from what is typed, and a number that is no IBAN is kept as typed in the field of today.
- The local code's label comes from one list by the store's country (routing number, BSB, IFSC, sort code), with a plain label for any other country.
- The buyer reads the number, the local code and the SWIFT/BIC at the payment step, on the order's page and in its e-mail; invoices and quotes that print the account, the API and MCP carry both.

## Is money paid on a customer's behalf kept apart from sales? (owner, 2026-12-25, poll 518, message 8148)
- Before: a funeral firm, a lawyer or a customs agent puts what it paid for its customer (a cemetery fee, a court fee, a duty) on the invoice of its own service; Profit and loss counted those lines as the firm's sales.
- Asked with three choices: a mark on the line with its default on the product; the mark on the line alone; as today. Owner: "Evet, satırda ve üründe işaret".
- Four columns, all `on_behalf` TINYINT(1) NOT NULL DEFAULT 0: `erp_invoice_items` (the sales line and the purchase line that pays it on), `products`, `erp_expenses`, `erp_expense_categories`. A quote's line and a quote template carry it in `erp_quotes.line_data`.
- Label "Paid on the customer's behalf". A line takes the product's mark when it is made and keeps its own; an expense takes its category's the same way.
- Profit and loss, Profitability and an order's Profit card leave marked lines out of sales and costs and show one row: invoiced, paid on, still to pay on. The VAT report shows such lines apart. The paper groups them under a subtotal of their own; e-documents stay as they are.
- Architect, on the sales side: the mark wins and the line carries no tax, taken off by the one function that builds lines; the mark on a product sets it to no tax and says so. An invoice equals its order: a line the order charged tax on is an ordinary sale, unmarked. A return follows the line it returns.
- Architect, on the paying side: a marked purchase line or expense keeps its supplier's tax as typed; that tax is never deductible, and what was paid on is the amount with it.
- No country's rule and no account code is built in: the mark says what the line is.

## Which columns do product attribute kinds get? (owner, 2026-12-25, poll 519, message 8165)
- Asked with two choices: all fifteen columns and a key; the attributes' eleven alone, pictures left out. Owner: "Evet, hepsi".
- The columns, their types and what each is for stand in `plans/product-attribute-kinds-rules.md` until the plan closes: six on `product_attributes`, four on `product_attribute_options`, one on `products_attributes_xref`, three and a key on `products_images_xref`, one on `products`.
- No new table and no section of its own: the owner chose to make Product Attributes stronger.
- No running shop changes: every attribute stays `text` and `choice`; one marked "A product can have several of these" becomes `quality`.

Related: docs/memory/plans/product-attribute-kinds.md, docs/memory/workflow/decisions-made-schema-117.md
