---
name: campaign-profile-seven-actions
description: Campaign profiles of a left cart, due review, ordered product, ending credit or access, changed subscription or its price turned into flows: the start, the days, the fields, the second conversion
module: campaign_profile_flow
---

## Which start does each of the seven become?
- `order_abandoned` → `order.abandoned`, `order_review_request` → `order.review_due`, `product_ordered` → `order.product_ordered`, `credit_expiring` → `credit.expiring`, `access_ending` → `access.ending`, `subscription_price_changed` → `subscription.price_changed`, `subscription_updated` → `subscription.updated`.
