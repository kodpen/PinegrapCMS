---
name: guest-shipment-lookup
description: Guest parcel lookup (track_shipment.php, PR #2116): order number + billing e-mail, neutral not-found answer, shipping fields only, how operators place it; limits in guest-shipment-lookup-limits
module: shipment_lookup
---

## What does it do?
- `track_shipment.php` (URL-called, standalone page like `legal_document.php`): GET shows the form, POST with the session token looks the order up and shows its parcels above the form. Shop off (`ECOMMERCE`) → "This page is not available." 404.
- Pure parts in `includes/fn/shipment_lookup.php`, tested in `tests/shipment_lookup_test.php`.

## How is the order matched?
- `pg_shipment_lookup_order_number()`: spaces, invisible format marks (`\p{Cf}`: zero-width space, direction and byte-order marks, since #13861) and a leading `#` dropped, digits only, at most 20 (BIGINT), leading zeros dropped; anything else is ''. `pg_shipment_lookup_email()`: trimmed, lower-cased, needs a name and a domain, at most 100 characters.
- `pg_guest_order_lookup()` (`includes/fn/guest_order_lookup.php`, loaded by its callers) is the lookup, shared with `withdraw.php` ([[withdrawal-page]]).
- `pg_shipment_lookup_order_id()` reads up to 20 placed orders (`status != 'incomplete'`) with that number and takes the one whose `billing_email_address` matches (`pg_shipment_lookup_matches()`, `hash_equals` on both normalised). A marketplace import may repeat a number, hence several rows.
- A wrong number and a wrong address give the same sentence ("No order was found with this order number and e-mail address."), so the page says nothing about which orders exist. A matched order without parcels says so ("No parcel has been shipped…"): both fields were right then.

## What does the answer show?
- `pg_shipment_lookup_parcels()` keeps only `number`, `carrier_name`, `url`, `status`, `shipped_at`, `delivered_at` per parcel, from `pg_shipment_rows()` through `pg_shipment_view()` (the row's carrier and link first, as on the order screens; `order-view-tracking-link.md`). No prices, items, addresses, names or recipient labels; rows of an address the order does not list are dropped.
- Status text: `pg_shipment_status_label()`, but a `created` parcel with a shipping date reads "Shipped": the panel's "Recorded" (no news from the carrier yet) told a buyer nothing. A bought label that has not moved has no shipping date (`pg_shipment_rows_told()`) and reads "Recorded". Dates in the site's date order (`DATE_FORMAT`).

## How does a visitor get back to the shop?
- The site's name (Site Settings, SEO title, else the host) stands above the heading as a link to the home page, before and after a lookup (`pg_shipment_lookup_home()`). Opened from a page in another language (`?pg_lang=`), it leads to that language's home page. Before, the page had no link at all.
- The Turkish text of "Track Your Shipment" (footer link and heading) is "Kargonuzu Takip Edin", formal like the rest of the footer. A template writes it into the footer at installation, so a site set up earlier keeps its old words.

## How is it limited?
- Per visitor address (10 an hour) and per e-mail address (10 failed lookups a day): `guest-shipment-lookup-limits.md`.
- The page answers `Cache-Control: private, no-store`; its POST does not mark the page cache dirty (`pg_page_cache_request_dirties()` list).

## How do operators place it?
- The Store, Boutique, Bookshop, Hello and Art Gallery (both with the shop) templates link it in their footers ([[design-template-shop-reference-track]]); nothing else links to it by itself. Step 11.0.45 (no schema change) leaves an `install_note()` naming the address and suggesting a menu item, the footer or the shipping e-mail. No designer token or palette entry was added (that would need `style_designer.js`).
- The Turkish starter's "Kargo Yola Çıktı" campaign profile is left as it is.
