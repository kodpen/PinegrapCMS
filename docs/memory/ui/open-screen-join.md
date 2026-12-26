---
name: open-screen-join
description: How a panel list or edit screen joins "an open screen shows what the assistant changed" with one line (data-pg-records), the kinds a change card can write, the screens done and left
module: assistant_panel, list_table
---

## How does a list join?
- One line in its source: `'records' => 'offer'` in `pg_list_table_source()` or `pg_list_table_printed()`. More kinds: a space between them. The table prints `data-pg-records`; the driver does the rest. A row's id is the record's id, or the line says how it is made: `'campaign*2'`, `'page*2 form*2+1'` (Content Review).

## How does an edit screen join?
- One call in its form tag: `<form method="post"' . pg_record_form_attributes('offer', $offer_id, $typed) . '>` (`includes/fn/assistant_panel.php`, which the screen loads for `pg_assistant_panel_subject()`). `$typed`: the form is drawn with what a refused save posted.
- Before it joins, its save must leave alone what nobody typed (`includes/fn/form_opened_values.php` or `*_was` fields): else a save from the "Reload" line writes the old values back. Hidden fields of those names follow by themselves.
- A block that only shows (a head, a card) gets `data-pg-records-part="name"`; `pg_record_head()` takes `'part' => true`. A time told from now in it stands in `<span data-pg-records-time>`.
- A field the screen's script draws itself: `form.pgRecordOwn['name[]'] = function (freshForm) {}`; work kept outside the fields: `form.pgRecordTyped`; after the values stand the form hears `pg-record-followed` (Edit Product uses all three, `product_builder.js`).
- What a script draws for itself beside its hidden field stands in an element with `data-pg-records-own`; a box that opens on a time told from now carries `data-pg-records-time`. Neither is compared.
- Neither list table nor form: `data-pg-records="menu_item:4 menu_item:7"` on the card shows the line.
- Try it: open the screen twice without a change; it must find no difference. Then a change while clean, one while typed, a save after each.

## Which kind does a card tell?
- The tag of its kind in `ws_change_types()`, or the kind's own name where it has no tag.

| Kind told | Changes | Screens |
|---|---|---|
| `product` | product, its stock, a new one, a set's or group's products | All Products, Edit Product: done |
| `order` | order, shipped | Orders, View Order: done |
| `contact` | contact | Contacts, Edit Contact: done |
| `page` | page, its text, translation, publishing, a design proposal | Pages, Edit Page: done |
| `product_group` | group, variant set | Product Groups, Variant Sets, Edit Product Group |
| `offer`, `gift_card`, `commission`, `cart_quote`, `return` | the same | their list and edit screen |
| `user_account`, `contact_group`, `campaign`, `form`, `comment`, `short_link`, `menu_item`, `common_region` | the same | their list and edit screen: done (`open-screen-site-records.md`) |
| `calendar_event`, `calendar`, `event_location`, `booking` | the same | their list and edit screen |
| `erp_account`, `erp_quote` | the same | Accounts, Quotes and their edit screens |
| `shipping_method`, `shipping_zone`, `tax_zone`, `country`, `state`, `currency`, `arrival_date`, `ship_date_adjustment`, `verified_address`, `referral_source`, `product_attribute` | the same | their list and edit screen under Commerce |
| `ad`, `ad_region`, `auto_dialog` | the same | their list and edit screen |

- Without a list and edit screen of this kind: `setting`, `file`, `folder` (File Manager), `translation_update`, `exchange_rates` and the Workspace's own kinds (tasks, notes, channels, tables), which its screen reads itself.

## How many are done?
- #21609: 4 kinds. #21729: 8 kinds and the three lists of `open-screen-site-records.md`. Left: the rest.
- `edit_currency.php`, `edit_erp_account.php` and `edit_product_group.php` have the guard already; read the others first. `pg_form_opened_keep()` puts what is stored into each posted field nobody changed.

Related: docs/memory/ui/open-screen-follows-assistant.md, docs/memory/core/form-left-open-hunt.md, docs/memory/ui/list-table-overview.md
