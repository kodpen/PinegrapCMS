---
name: panel-shared-keys
description: Short keys read in the wrong sense (SEO, Created, Given, Return, audit actions, UTM Medium, Quotes, reviews, Edit/Restore, Open, May) and the separate keys used instead
---

## Which shared keys were wrong, and how were they fixed (#3608)?
- `SEO` read "Ar.Mot.Opt."; it is "SEO" in Turkish too. Value only: every SEO label uses the key.
- Item, Items, Plate, Complete, Body, Browse: [[item-word-product-or-list]].
- `Given` is "Verildi", a state: the cheque status (`includes/erp/cheques.php`) and the privacy export's consent (`privacy_export.php`). The cheque direction on `erp_cheques.php` (row label and filter, beside `Received` "Alınan") uses its own key `Given out` = "Verilen".
- `Created` is "Oluşturulma", a column header used by about 30 lists. The audit trail's `create` action label (`pg_audit_view_labels()`, `includes/fn/audit_view.php`) uses its own key `Record created` = "Oluşturuldu" (#3712).
- The audit trail's other names (`pg_audit_view_labels()`): the `order_return` type uses `Return request` = "İade talebi"; the actions `cancel`, `refund`, `export`, `merge` read the state keys `Cancelled`, `Refunded`, `Exported`, `Merged` and use `Record cancelled` "İptal edildi", `Record refunded` "İade edildi", `Record exported` "Dışa aktarıldı", `Records merged` "Birleştirildi".
- `Return` is "İade Faturası", the ERP return invoice only. A shopper's return is `Return request`, its number `Return No.`, the way back of a trip `Return date`; a flow's `run_id` is `Flow run`, not the button `Run` (#22034).
- The UTM field `utm_medium` on the visitor report, the order report and the visit details read `Medium` "Orta" (a size, a font weight); it uses `UTM medium` = "Mecra".
- The uptime note on the general settings ("Uptime monitors can poll this address…") read "Erişilebilirlik izleyicileri", the a11y report's word. It is "Çalışma süresi (uptime) izleyicileri …", colon kept.

- The flow screens (`fl_*` in `includes/workspace/flows.php`) read `State` "Eyalet/İl", `Last run` "Son koşum", `Redo` "İleri al", `People` "İnsanlar", `Join` "Katıl" and more. They use `Flow state`, `Last flow run`, `Event start`, `Join start`, `Approval given`, `Approval expired`, `Wait hours`, `Wait days`, `People to share with`, `Redo change`, and `Done` for the run flag (#3754); pinned in `tests/workspace_flows_labels_test.php`.
- The comments quote starter (`includes/fn/widgets_starters.php`) read `Quotes` "Fiyat Teklifleri" (the ERP screen); it uses `Quotations` = "Alıntılar". The product rating line read `reviews` "degerlendirmeler", the design templates' slug key; it uses `review(s)` = "değerlendirme". Slug keys are for addresses only (#4204).
- A collection item revision's source (`pg_record_revision_source_label()`, `includes/fn/record_revisions.php`) read the button keys `Edit` / `Restore`; it uses the nouns `Edited` = "Düzenleme" and `Restoration` = "Geri yükleme" (`Restored` is "Geri yüklendi", a state used elsewhere) (#4204).
- `Open` is "Açık", a state (invoice, cheque, quote, task, forum filters). The action on a button or link (delivery notes' order picker, the audit trail's record link, the Audit Trail settings card, the designer's dropdown and navbar toggles beside `Close`) uses `Open it` = "Aç"; pinned in `tests/erp_waybill_invoice_link_test.php` (#4368).
- `Service` is "Servis" (carrier, mail, DNS, workshop). The service of a booking or a queue number uses `Service (booked)` = "Hizmet", `Services (booked)` = "Hizmetler" (`if_known`, else the plain word).
- `May` is the long month "Mayıs". A short month name comes only from `pg_short_month_names()` (`includes/fn/core.php`, keys `Jan`…`Dec`), which reads May from `May (short month name)` = "May" (`if_known`, else `May`). Short dates wrote "17 Mayıs" beside "22 Nis" (#12702); pinned in `tests/absolute_time_datetime_test.php`.

## What is the rule?
- A short key keeps the sense most screens use; a screen that needs another sense gets a longer key ([[translation-rules]]). Values and the source are pinned in `tests/panel_shared_keys_test.php`.
- The same English word on screen in both senses (Events, Purchase, Answer): [[panel-shared-keys-same-english]].
