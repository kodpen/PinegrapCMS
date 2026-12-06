---
name: tiktok-shop-package-change
description: A TikTok Shop package whose id changes after import (a package given later, a split) comes back from the pull cancelled and its order is cancelled; a combine is a known gap (#13096)
module: tiktok_shop
---

## What if a package's id changes after import?
- TikTok gives a package to items imported under the order's id, and a split in Seller Center replaces a package with new ids; the detail then never names the old id again.
- The pull reads the account's map rows of each detail answer's orders (`mp_tiktok_shop_earlier_packages()`) and answers each earlier package the detail no longer names, not already CANCELLED, as a CANCELLED package (`pg_tiktok_shop_vanished_packages()`, pure). `mp_order_cancellations_first()` applies it first: the old local order is cancelled and its stock comes back before the new package takes it, as Trendyol's split. No key change.
- Architect (2026-12-06): this way, not re-keying the row on `<order>:<package>` and moving it. A shop that had started picking the first order sees it cancelled.
- Known gap, a combine (two orders into one package): an order one of whose packages another order holds (map row, or another order of the same detail answer) keeps its earlier packages, so its first order stays open; the second order's items in the shared package are skipped as already here. Checked by hand.

## What did it fix?
- #13096: the new id came in as a second local order, the stock was taken twice and pushed to the other marketplaces, and the first order stayed open. Tests: `tests/tiktok_shop_package_change_test.php`.
