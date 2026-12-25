---
name: erp-account-prices
description: ERP account prices (4.94) in the line editor and, with erp_storefront_account_prices (10.59), in the store: the two layers, the campaign rule (erp_storefront_price), where the shop applies them.
---

## What are account prices? (`includes/erp/price_lists.php`, 2026.4.4 step 4.94)
- Terms agreed with one account, sales only: a price per product (`erp_account_prices.price`, replaces the list price) or a per-product discount (`discount_rate`), and an account-wide discount for everything else (`erp_accounts.discount_rate`). `erp_account_price_terms($account_id, $product_id)` gives them; kept in the catalogue's price basis. Edited on `erp_account_prices.php`.
- Add a product (search, "Add") puts it on the list with neither a price nor a discount; the terms are typed on the list next. Such a row sets nothing: `erp_account_price_terms_pick()` passes it over and the discount on everything else applies. Before, Add copied the list price in, and as a price wins over a discount on the same row, a discount typed next never applied in the editor or the store, and the row hid the account-wide discount.
- The Account prices badge on the account card (`erp_account_price_count()`) counts only rows whose product exists, as the list (`erp_account_price_rows()`, INNER JOIN) shows them.
- The list shows every row with the product's code and "Net price", what the dealer pays, never above the list price (`erp_account_price_net()`; a whole unit in a yen shop); paper and export carry both.
- A supplier-only account gets no Account prices button on its card (like the quote links, #5890); opened directly, the screen warns the terms apply to sales only. Stored terms stay.
- The account-wide discount is read by `erp_account_discount_rate_parse()`: digits with one decimal mark, 0 to 100, empty for none; anything else is refused and the stored value kept (`erp_fx_rate_in()` dropped the minus: -5 saved 5, `abc` saved 0).

## How does the line editor use them?
- `erp_product_for_line()` carries them as `account_terms`; `assets/js/erp_invoice_editor.js` applies them on sales only (invoices and quotes): an own price fills the unit price, a discount the discount box. The store's campaign is then left off: agreed terms stand in for it and never stack. The line stays editable.
- On a sale in another currency than the store's main one, the editor leaves the unit price empty, as it does on a purchase: the list price and the account price are main-currency figures. The hint names the one to convert ("List price …; type it in the document's currency", or the account's own price). Before, 1.250,00 TRY went in as 1,250.00 USD.
- When the account changes on a Sales invoice or a Quote, the price and discount a pick wrote, and not edited since, are written again with the new account's terms; a note under the lines counts the lines (`erp-price-account-change.md`).

## How does the store use them? (2026.4.10 step 10.59)
- Only while `config.erp_storefront_account_prices` is on (`ERP_STOREFRONT_ACCOUNT_PRICES`), for the signed-in member's own active customer account, not in a staff ghost session, never for a gift card or a donation.
- `pg_erp_member_prices()` (`includes/fn/ecommerce.php`) lists the products the terms make cheaper, read once per request. The catalogue price map (`get_discounted_product_prices()`) and the cart (`update_order_item_prices()`, `apply_offers_to_cart()`, `get_best_offer_id()`) weigh them.
- One rule: `erp_storefront_price($list, $terms, $offer_price)` (`includes/erp/storefront.php`): the lower of the account price and the campaign price wins, a tie leaves the campaign; with no terms the answer is exactly the list or campaign price, so a store with the setting off prices as before.
- At the counter (Create Order) and in `POST /orders` the customer's agreed prices always apply, with the setting off too: `commerce/counter-sale-base-currency.md`.
- A new path to a shop price goes through this function. Feeds and other listings that must not show one member's prices call `get_discounted_product_prices(false)`.
