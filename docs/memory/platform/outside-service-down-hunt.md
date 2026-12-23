---
name: outside-service-down-hunt
description: Bug hunt of outside services that are slow, closed or answer something else (2026-12-22, #18279): address and map lookups, exchange rates, carriers, translation, AI, Kodpen API; fixed, clean, left
---

## What was fixed, and where is it described?
- UPS, USPS and FedEx asked again for every method while closed: `commerce/carrier-api-rates-and-tokens.md`.
- Geliver and Sendcloud prices held checkout for 45 to 120 seconds: `commerce/carrier-label-rate.md`.
- Address suggestions, Near me and the coordinates buttons held the session: `commerce/address-autocomplete-hunt.md`, `platform/place-coordinates.md`.
- Exchange rates: a wait per currency, a non-number stored as 1, a failed run counted as the day's: `commerce/exchange-rates-update.md`.
- Google translation waited 40 seconds a batch: `core/content-translation-google-lasting-error.md`.

## What read clean?
- Carrier status job: three failures stop a driver, a failed answer writes nothing, the place is kept after every parcel.
- Live label prices: one failure a request, then the stored price up to 7 days old.
- Address verification (USPS): no usable answer is logged and the shopper goes on.
- VAT check (VIES): unavailable is never kept, VAT is charged and the shopper is told.
- Location database: the old copy stays until the new one is built, one try in twelve hours.
- Google reviews: the last good copy stays; one page asks, the others wait for the retry time.
- Update check: a failed check keeps `software_update_available`; it takes the bell row (`update-check-errors.md`).
- Pinegrap AI: no answer holds the calls for 60 seconds and keeps the licence state known before.
- An empty translation is refused (`pg_tr_result_check()`), so no stored one is overwritten.

## What was left?
- `bug` issues, their files held by other PRs: the licence card forgets a confirmed licence (#18233); a Google timeout midway fails the texts not reached (#18234); one engine on hold stops the other engine's updates (#18235).
- UPS and USPS prices have no stored fallback older than a day (`commerce/shipping-label-checkout-rate.md`).
- A Pinegrap AI translation call may take 500 seconds inside the light lane (`workspace/workspace-ai-call-timeout.md`).
