---
name: carrier-webhook-hunt
description: Bug hunt of carrier labels and the carrier webhook (2026-12-18, #16182): created over a parcel on its way fixed, what read clean, what was left
module: carrier_webhook
---

## Which area was hunted?
- `includes/fn/carrier_webhook.php` and `carrier_webhook.php` whole; `includes/fn/carrier_labels.php` (registry, answer shape, masking, settings decide, store, save, forget keys).
- The five drivers' webhook readers, register and remove; `shipment_label_auto.php`, `shipment_label_chooser.php`; the tracking decision and apply in `shipment_tracking.php`.
- Earlier: #13428 (retired keys, `carrier-webhook-retired-keys.md`), #13601 (labels, `shipment-labels-hunt.md`), carrier API #12527, #12700 (`carrier-api-hunt.md`).

## What was fixed?
- A `created` answer moved a parcel in transit or out for delivery back to created: a Basit Kargo status change without a time (READY_TO_SHIP, NEW) that came late or was sent again, or a poll answer for a shipment the service reports as not scanned for a while. Now never written over those two (`carrier-label-track-not-scanned.md`).

## What read clean?
- Receiver answers and their order (405, 404, 429, 503, 403, 401, 413, 401 signature, 400, 200), key and retired-key checks, body limit, header names, unknown note, label lookup (active first), decide (return, inactive, closed, stale, same), apply through the write path.
- Sync: register, re-register for new keys, failed registration keeps the key, switch-off and Disconnect drop it, by-hand make/drop, card row texts.
- Readers: Geliver TRACK_UPDATED, Shippo both message shapes, Sendcloud status ids and times (s/ms), signature, integration pick and removal, Kargonomi event filter, signature (hex/base64) and secret keep/drop, Basit Kargo both messages.
- Automatic label candidates, walk, due check and failed row; chooser rows and prices.

## What was left?
- A registration the service made but whose answer gave no readable id (Kargonomi's undocumented shape) is retried on every save of the Shipping card, which can leave duplicate webhooks at the service; each message is then recorded once.
- Sendcloud status id 13 (announced, not collected) reads as in transit through `handover_delay`; kept as the tracking path reads it.

Related: docs/memory/commerce/carrier-webhook.md, docs/memory/commerce/carrier-label-track-not-scanned.md
