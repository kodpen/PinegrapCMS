---
name: product-feed-seller
description: Product feeds, Seller name and Seller website left empty in Site Settings: the build uses the organization's name and the site's address, a typed value wins, what the boxes show
---

## Which seller does a feed name when the boxes are empty?
- Seller name: the organization's name. Seller website: the site's address. `pg_product_feed_seller_fallback()` reads both and `pg_product_feed_settings_options($settings, $fallback)` puts them in at every build, for the rows and for the XML feed's head.
- A typed value is kept and wins. Each box falls back alone.
- With no Seller name and no organization's name an OpenAI feed is refused with `no_seller_name`.
- Why (#20954): the screen showed the name filled in while the build read the empty setting, so a feed switched on elsewhere was refused.

## What do the two boxes show?
- Only what is stored. The fallback is the box's placeholder and one line under the group Seller says it, so a save of the pane stores nothing nobody typed.
- A name stored by an earlier save counts as typed and stays; it follows a rename of the organization while it equals the old name (`platform/company-renamed-hunt.md`).

Test: `tests/product_feeds_test.php` (`test_product_feeds_seller_left_empty`), `tests/settings_commerce_programmes_test.php`.

Related: docs/memory/commerce/product-feeds.md, docs/memory/commerce/product-feed-serving.md
