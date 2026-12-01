---
name: amazon-orders
description: Amazon orders by the scheduled pull (searchOrders, seller-shipped, paced) into mp_import_order() in the order's currency; a parcel confirmed with carrier and tracking number
module: amazon
---

## How do Amazon orders come in?
- Only by the job's pull (`mp_amazon_pull_orders()`, `connectors/amazon.php`); no notice (it needs AWS).
- `GET /orders/2026-01-01/orders` (searchOrders) with `lastUpdatedAfter`/`Before`, the account's marketplace, `fulfilledBy=MERCHANT`, `includedData=BUYER,RECIPIENT,PROCEEDS,FULFILLMENT`, next pages by token (`pg_amazon_orders_path()`).
- An Amazon account saved before AZ6 has `pull_orders` 0: switch "Bring orders in from this marketplace" on in its settings.

## How is the Orders API's slow pace kept?
- searchOrders refills a call every three minutes (0.0056 a second, burst 20). `pg_amazon_order_window()`: no pull while the cursor is less than ten minutes old (`pg_amazon_order_gap()`), so a caught-up account is read every ten minutes; the window runs from the cursor minus 5 min to now minus 3 min or a day past the cursor. A first pull starts a week back; a backlog moves a day a pass.
- 20 pages at most a pass. A 429 answers what was read, `complete` false and no error; another fault answers them with its error. The cursor moves to the window's end only once the last page (no `nextToken`) was read.
- Open fault #12689: a window needing more pages than a pass reads restarts at page 1 and never moves.

## What is one package? (`pg_amazon_order_package()`, pure, `includes/fn/amazon.php`)
- One order is one package: `orderId` is both ids. `placed_at` is `lastUpdatedTime`, the cursor's scale.
- No package: PENDING or PENDING_AVAILABILITY (not paid), `fulfilledBy` AMAZON (no FBA orders, `marketplace-amazon.md`).
- `remote_status` = `fulfillment.fulfillmentStatus`. `mp_amazon_order_stage()`: CANCELLED cancelled, SHIPPED shipped, the rest (PARTIALLY_SHIPPED, UNFULFILLABLE too) open.
- Currency: `proceeds.grandTotal.currencyCode`, else the unit price's, else the marketplace's. Money: `pg_amazon_minor()`, amount × 100, `round()`, a negative amount counts as its size.
- Line: `code` and `sku` = `product.sellerSku`, price = `product.price.unitPrice` (as the buyer paid it), tax 0 (the tax Amazon collects is Amazon's, as eBay's), `discount_total` = the item's DISCOUNT breakdown less its SHIPPING subtype. Shipping = the items' SHIPPING less that subtype (`pg_amazon_item_money()`).
- Buyer: name, e-mail, company; the delivery address is also the billing address.

## What happens to an order without an address?
- Name and street come only with Amazon's roles for buyer data; without them `deliveryAddress` holds the city and country only. No `addressLine1`: imported without an address, with `notice` "Amazon gives this application no buyer address. Ship this order and confirm it in Seller Central." (not on a cancelled order). The importer keeps it in `last_error`, so `mp_sync_ship_pending()` passes the package by, as Etsy's (`etsy-orders.md`).

## How is a shipment sent back?
- Provider row: `ships_itself` and `open_statuses` UNSHIPPED only; a partly shipped order is finished in Seller Central.
- `mp_amazon_ship_package()`: `POST /orders/v0/orders/{orderId}/shipmentConfirmation` with `marketplaceId` and `packageDetail`: `packageReferenceId` 1, carrier, tracking number, `shipDate`, every line's `orderItemId` and quantity (`pg_amazon_shipment_body()`). 204 writes `remote_status` SHIPPED.
- Carrier (`pg_amazon_carrier()`): UPS, USPS, FedEx, DHL, Deutsche Post, DPD, Royal Mail for the shop's list; else `Other` with `carrierName` the carrier's name.
- A refusal goes to `last_error`; no answer, no connection, 429 or 5xx waits for the next pass.

## What is not verified?
- Built in AZ6 of `plans/sales-channels-global.md` from Amazon's reference pages; fixtures `tests/fixtures/amazon/orders.json`, `orders-no-address.json`, `shipment-error.json`; tests `tests/amazon_orders_test.php`.
- Unverified: whether BUYER/RECIPIENT without the roles only leaves fields out; the unit price's tax.
