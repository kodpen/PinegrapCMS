---
name: bug-hunt-areas-carrier-labels
description: Bug hunt of the carrier label driver layer (2026-12-05, #13787): two faults fixed (Aras delivery hour, label fetched again in PDF for a ZPL account), what read clean
module: carrier_labels
---

## What did the hunt read?
- `includes/fn/carrier_labels.php` whole: registry and loading, `pg_label_can()`, `pg_label_call()` (argument padding, the Throwable catch, secret masking), `pg_label_answer()` and its refusals, SVG check, settings (decide, check, store, save, test, forget keys, the Shipping card rows) and the Connections page's save in `connections.php`.
- `includes/shipping/aras.php` whole: no hunt had read it. The other drivers had their own hunts (`bug-hunt-areas-geliver-driver.md`, `-basitkargo-driver.md`, `-kargonomi-driver.md`, `-sendcloud.md`, `-shippo-driver.md`) and were read only where the layer meets them.

## What was fixed?
- Aras: a delivery date written with a midnight time (`28.10.2026 00:00:00`, or the DataSet's `…T00:00:00+03:00`) kept midnight and dropped `TESLIM_SAATI`, so a parcel was recorded delivered hours early (`pg_label_aras_time()`, `commerce/carrier-label-aras.md`).
- A label asked for again when create gave no document, and a reprint of a label not kept, went out in the driver's first format (PDF) whatever the account's Label Format said: a ZPL account of Aras or Sendcloud got a PDF. Now `pg_label_fetch_format()` (`commerce/carrier-label-fetch-format.md`).

## What read clean?
- Masking (each driver has one secret but Sendcloud, whose two are unrelated keys), the answer shape and its unclear refusals, the SVG check (labels are shown only as an image or a sandboxed download), driver registration and paths, the settings decide and its auto label time, notices escaped once.
- Aras: SOAP envelope and escaping, DOCTYPE refusal, the unclear cases of SetOrder and CancelDispatch, the cancel after a registration without a label, phone and integration code, status words.

## What was left?
- Aras sends the province by name as the store keeps it (older spellings included); whether Aras takes those is unverified, as the rest of `commerce/carrier-label-aras.md`.
