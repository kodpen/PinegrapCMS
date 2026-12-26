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
- A save without a guard gets one by `pg_form_opened_post()`; an editor, a table or a page of small forms joins its own way: `open-screen-shop-records.md`.
- Try it: open the screen twice without a change; it must find no difference. Then a change while clean, one while typed, and a save after each.

## Which kind does a card tell?
- The tag of its kind in `ws_change_types()`, or the kind's own name where it has no tag.

| Kind told | Changes | Screens |
|---|---|---|
| `product` | product, its stock, a new one, a set's or group's products | All Products, Edit Product: done |
| `order` | order, shipped | Orders, View Order: done |
| `contact` | contact | Contacts, Edit Contact: done |
| `page` | page, its text, translation, publishing, a design proposal | Pages, Edit Page: done |
| `product_group` | group, variant set | Product Groups (Catalog Manager), Variant Sets, Edit Product Group: done |
| `offer`, `gift_card`, `commission`, `cart_quote`, `return` | the same | their list and edit screen: done |
| `form`, `comment` | the same | their list and edit screen |
| `user_account`, `contact_group`, `campaign`, `short_link` | user, contact group, e-mail campaign, short link | their list and edit screen |
| `calendar_event`, `calendar`, `event_location`, `booking` | the same | their list and edit screen |
| `erp_account`, `erp_quote` | the same | Accounts, Quotes and their edit screens: done |
| `shipping_method`, `shipping_zone`, `tax_zone`, `country`, `state`, `currency`, `arrival_date`, `ship_date_adjustment`, `verified_address`, `referral_source`, `product_attribute` | the same | their list and edit screen under Commerce: done |
| `ad`, `ad_region`, `common_region`, `auto_dialog`, `menu_item` | the same | their list and edit screen |

- `user_account`, `contact_group`, `campaign`, `form`, `comment`, `short_link`, `menu_item`, `common_region`: done, `open-screen-site-records.md`.
- Without a list and edit screen of this kind: `setting`, `file`, `folder` (File Manager), `translation_update`, `exchange_rates` and the Workspace's own kinds (tasks, notes, channels, tables), which its screen reads itself.

## How many are done?
- #21609: 8 screens, the list and the edit screen of 4 kinds. Left: the other 34 kinds of the table, most with a list and an edit screen, about 65 screens. More lists show a done kind and can join with their line: Duplicate Products, a contact's orders, Content Review.
- `edit_comment.php` and `edit_user.php` use `form_opened_values.php` already; the others are read first.

Related: docs/memory/ui/open-screen-follows-assistant.md, docs/memory/core/form-left-open-hunt.md, docs/memory/ui/list-table-overview.md
