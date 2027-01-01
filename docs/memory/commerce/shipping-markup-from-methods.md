---
name: shipping-markup-from-methods
description: Where the shipping cost and delivery time in a product page's structured data come from when no Standard Shipping Rate is typed: which shipping methods are told, when no cost or no time is written
module: seo, seo_settings_fold
---

## Where does `shippingDetails` come from?
- A typed "Standard Shipping Rate" (SEO › Structured data) wins: one block for the merchant country, with the two Transit Time boxes, as before.
- Left blank: `includes/fn/shipping_markup.php` (loaded by `pg_product_merchant_jsonld_parts()` alone) builds a list from the shipping methods. The country is the method's zone's, not the merchant country. Architect (2027-01-01).
- The Transit Time boxes hold 1 and 3 on a shop that never touched them, so without a typed rate they are not read: a time nobody gave is not told.
