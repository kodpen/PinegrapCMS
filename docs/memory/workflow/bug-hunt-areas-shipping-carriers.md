---
name: bug-hunt-areas-shipping-carriers
description: The shipping carriers bug hunt (2026-12-01, #12700): UPS, FedEx and USPS in carrier_api.php, their callers in shipping.php and their settings screens; read clean, no fault fixed, screens not opened
module: carrier_api
---

## Which area was hunted?
- `includes/fn/carrier_api.php` (UPS, FedEx, USPS: tokens, live rates, delivery dates, the address check), its callers in `shipping.php` and its settings screens: the carriers' pages of Connections and the Shipping card of Site Settings › Ecommerce.
- The first hunt of the file (#12527, `commerce/carrier-api-rates-and-tokens.md`) read the tokens and the rate readers and fixed two faults. This one read what it left: the callers, the screens and the save paths.

## What was read clean?
- `carrier_api.php` whole: definitions, `pg_carrier_api_keys_decide()`, `pg_carrier_api_choice_refusal()`, forget, save (token dropped on any change), token request, parse, cache and lock, HTTP and headers, the 401 retry, error text, `pg_carrier_api_settings_fields()`, the test button, `pg_carrier_api_settings_save()` (only a changed environment written), the UPS, FedEx and USPS builders and readers.
- `shipping.php`: `get_delivery_date()` (5-digit ZIP for USPS and FedEx, cache read and write on the same key), `get_usps_delivery_date()`, `get_fedex_delivery_date()` (FedEx Ground from its transit days), the UPS and USPS parts of the real-time rate (cache by service, ZIP and measures; one request per package; only enabled services cached), the USPS address check and its warning hash.
- `connections.php`: `carrier_save` / `carrier_remove` (Disconnect posts `connections_return` from the page form), `connections_carrier_page()`. `includes/settings/commerce.php` and `commerce.save.php`: the Shipping card's carrier blocks, the switch refusal, the environment save after the card.
- `pg_shipping_method_quick_ready()` and the method form's service picker (USPS offered with the retired Web Tools user ID too, as `ui/shipping-method-service-picker.md` keeps).

## What was seen and left?
- `pg_ups_measure()` prints a tiny float in exponent form (`1.0E-5`) and lets a value over 999.99 reach seven characters; no real weight or side reaches either.
- `get_delivery_date()` asks USPS on every US checkout and logs "cannot get delivery dates" when the new keys are missing; the date falls back to the method's own count, so nothing wrong is shown.
- The log lines still say the keys are "set in the site settings", while they are typed on the carrier's page of Connections. Left: a text change needs new translation keys.
- The carrier tracking links (`pg_shipping_carriers()` in `includes/fn/ecommerce.php`) were not read: the file was held by #12693.

## Were the screens opened?
- No. `tools/setup_sandbox.sh` failed twice: the Ubuntu mirrors answered 503/504 and `mariadb-server` could not be installed. The carriers' pages and the Shipping card wait for the next hunt with a sandbox, at 1,440 and 390 px, light and dark.

Related: docs/memory/commerce/carrier-api-rates-and-tokens.md, docs/memory/ui/connections-shipping-services-page.md
