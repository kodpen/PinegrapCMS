---
name: product-bundles-hunt
description: The product bundles bug hunt (2026-12-11): faults fixed in the bundle card, the stock and price cache and the bundle in the cart, what read clean
module: bundles
---

## Which area did the hunt read?
- `includes/fn/bundles.php`, the Bundle card of the product screen (`pg_pb_render_bundle_card()`, `assets/js/product_bundle.js`) and the callers of the cache. Tests: `tests/bundles_test.php`.
