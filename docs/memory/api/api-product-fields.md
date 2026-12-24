---
name: api-product-fields
description: Product fields POST and PATCH /products take beside name, price and stock (shipping cost, quantities, messages, market prices, address, rate class): what each refuses and which setting it needs
---

## Which fields of the product screen can the API write?
- Beside the older ones: `extra_shipping_cost`, `primary_weight_points`, `secondary_weight_points`, `container_required`, `preparation_time`, `inventory` (on update too), `backorder`, `out_of_stock_message`, `selection_type`, `default_quantity`, `minimum_quantity`, `maximum_quantity`, `reward_points`, `order_receipt_message`, `custom_field_1` to `custom_field_4`, `market_prices`, `address`, `tax_class`, `vat_exemption_code`. `GET /products` gives every one back in the form it is sent.
- The readers and checks are in `includes/api/product_fields.php`; both routes call them, so MCP takes the same fields.
- Not taken: `access_when_paid`, `created_timestamp`, `preorder_limit`, and anything of a gift card's tax.

## What happens to a field the shop's settings hide on the screen?
- It is refused with a sentence that names the setting, never stored unseen: the shipping fields while Shipping is off, a custom field with no label, `tax_class` while rates by the buyer's country are off, `market_prices` for a market the shop does not have.
- The value the product already has is taken, so a product read by GET can be sent back whole.

## In which money are the amounts?
- `extra_shipping_cost` in the shop's currency, minor units, as `price`. `market_prices` is an object of market id => minor units of that market's own currency; only the markets named change, null takes one off.
- Every currency is kept in hundredths, so ¥1,500 is 150000. An amount a currency without cents cannot show (150050 in JPY) is refused, not rounded.

## Why is a taken address refused here and numbered on the screen?
- `address` is the last part of the product page's address (Catalog Name). The screen adds `[1]` to a taken one and shows it; a caller would not learn that the address is another one than it sent. A new product with no `address` still gets one from its title, numbered when taken.

## Why does a quantity on its own get refused?
- Minimum, maximum and default quantity are checked together with the stored ones, by the screen's rule (`pg_pb_number_fields_problem()`): a new maximum below the stored minimum is refused.
