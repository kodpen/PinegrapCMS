---
name: bug-hunt-areas-shipping-carriers
description: The shipping carriers bug hunt (2026-12-01): UPS, FedEx and USPS in carrier_api.php and the screens that set and use them; what was read, fixed and left
module: carrier_api
---

## Which area was hunted?
- `includes/fn/carrier_api.php` (UPS, FedEx, USPS: tokens, live rates, the address check) and its settings screens: the carriers' pages of Connections and the Shipping card of Site Settings › Ecommerce. An earlier hunt (#12527, `carrier-api-rates-and-tokens.md`) read the tokens and the rate readers.
