---
name: api-product-fields
description: Product fields POST and PATCH /products take beside name, price and stock (shipping cost, quantities, messages, market prices, slug, rate class): what each refuses and which setting it needs
---

## Which fields of the product screen can the API write?
- `extra_shipping_cost`, `primary_weight_points`, `secondary_weight_points`, `container_required`, `preparation_time`, `inventory` (on update too), `backorder`, `out_of_stock_message`, `selection_type`, `default_quantity`, `minimum_quantity`, `maximum_quantity`, `maximum_quantity_scope`, `maximum_quantity_days`, `reward_points`.
- `order_receipt_message`, `custom_field_1` to `custom_field_4`, `market_prices`, `slug`, `tax_class`, `vat_exemption_code`, `access_when_paid`, `proof_required` (`commerce/order-line-proofs-model.md`).
- Also `withdrawal_exempt`, the code of the reason a product has no right of withdrawal, null for none, and `purchase` where `selection_type` is `donation` (`commerce/product-withdrawal-mark.md`).
- Also `content_amount` with `content_unit` (`commerce/product-content-doors.md`).
- `GET /products` gives each back under the same name in the form it is sent. The exception is `inventory`: it is written as true or false and read as `inventory.tracked`, beside the count.
- The readers and checks are in `includes/api/product_fields.php`; both routes call them, so MCP takes the same fields (PR #19699).
- Not taken: `created_timestamp` and the tax of a gift card product.
- `preorder_limit` is taken by POST only (`products_update` has no bytes left for it): `commerce/preorder-limit.md`.

## What happens to a field the shop's settings hide on the screen?
- It is refused with a sentence naming the setting, never stored unseen: the shipping fields while Shipping is off, a custom field with no label, `tax_class` while "Rates by the buyer's country" is off, `market_prices` for a market the shop does not have.
- The value the product already has is taken, so what GET gave can be sent back whole.

## In which money are the amounts?
- `extra_shipping_cost` in the shop's currency, minor units, as `price`. `market_prices` is an object of market id => minor units of that market's own currency; only the markets named change, null takes one off.
- Every currency is kept in hundredths, so ¥1,500 is 150000. An amount a currency without cents cannot show (150050 in JPY) is refused, not rounded.

## Why is a taken slug refused here and numbered on the screen?
- `slug` is the last part of the product page's address (Catalog Name). The screen adds `[1]` to a taken one and shows it; a caller would not learn that the address is another one than it sent, so it gets 409 `slug_taken`. A character the screen would change is refused with the form that would do.
- A new product with no `slug` still gets one from its title, numbered when taken. A changed slug leaves no redirect from the old address, as on the screen.

## Which fields are checked against others?
- Minimum, maximum and default quantity together with the stored ones, by the screen's rule (`pg_pb_number_fields_problem()`): a new maximum below the stored minimum is refused.
- A product on pre-order cannot have `backorder` switched off. A bundle's stock follows its products, so `inventory` is refused on it, while its `backorder` is a choice of its own. A donation cannot be part of a bundle.
- `vat_exemption_code` is three digits when the shop's country is Turkey; elsewhere letters, digits, dots, slashes and hyphens (VATEX-EU-O).
