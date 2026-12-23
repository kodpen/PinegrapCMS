---
name: dealer-buys-hunt
description: Bug hunt of a dealer who buys at their own prices (2026-12-23): the agreed price on every page, in the cart, at the counter and on the invoice; what was fixed, what read clean, what was left
module: ecommerce
---

## Where does a dealer meet their own price?
- A dealer is a member whose contact has an active ERP customer account with agreed terms, while Settings › Accounting › "agreed prices in the store" is on (`erp/erp-account-prices.md`). The one rule is `erp_storefront_price()`: the lower of the agreed price and the campaign price.
- Pages that show a price read `get_discounted_product_prices()`; what is published to everyone reads `get_discounted_product_prices(false)`.
