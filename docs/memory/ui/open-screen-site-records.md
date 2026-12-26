---
name: open-screen-site-records
description: Users, contact groups, campaigns, submitted forms, comments, short links, menu items, common regions: how their open screens show what an assistant changed
module: assistant_panel, list_table, form_opened_values
---

## Which screens of the site's records follow an assistant's change?
- The list and the edit screen of `user_account`, `contact_group`, `campaign`, `form`, `comment`, `short_link`, `menu_item` and `common_region` (#21729). Also Duplicate Products, a contact's orders and Content Review, which show products, orders, pages and records.
- `view_regions.php` names a kind for the common regions alone: the other filters print other tables, whose ids would meet.
- A menu's items (`view_menu_items.php`) are a plain table with a sort panel that holds the same names, not a list table: the line "This record has changed." with "Reload" stands above it, also when an item was deleted.

## Which saves put an old value back before?
- Seen on the sandbox (2026-12-26): a record changed while its form was open, something else typed, saved. Edit Short Link, Edit Contact Group, Edit Campaign and Edit Common Region wrote the old name, address, subject, body, text and subscription type back.
- Now a field nobody changed takes what is stored, before the checks (`pg_form_opened_post()`), so a refusal and what the save sets off go by it too.
- A switch turned off meanwhile has no field in what `pg_form_opened_post()` returns: the save lays only what was not posted from `$_REQUEST` under it, or the old "1" comes back. An empty id stays `''`, never 0, which a check reads as a choice.
- Fields that are one choice go together: where a short link leads; the kind of a contact group with its rules.
- The minimum order of a contact group is compared as an amount, a campaign's send time as it is stored. What cannot be read counts as typed, so the save still refuses it.
- Edit User, Edit Comment, Edit Menu Item and Edit Submitted Form had their guard. A role or a right changed meanwhile refuses the save of Edit User (`rights_was`); once the screen has followed, the save goes through.

## How is a common region's text known to be untouched?
- The rich text editor writes even a text nobody touched its own way, so the posted text does not tell. The form asks the editor when it is sent (`checkDirty()`) and posts `content_untouched`. After a refused save the field is left out: the editor then opens with what was typed.

## What does a screen show instead of following?
- Edit Submitted Form: a record completed or reopened meanwhile has other buttons, so the line with "Reload" stands (`complete_shown`). The Summary's "Last Modified Date" stays as drawn when only an answer changed.
- Edit Contact Group with other rules, Edit Menu Item with another parent or other items under it, Edit Short Link that gets or loses its QR code: the line.
- Edit Comment: the publish date of a comment without one is an hour from now; it is no value of the record and is not compared.

## Who learns of a change?
- The refresh reads the screen's own address and the list's own source: a user without the right got "Access denied" from all eight screens and from the lists, with no word of the record.

Tests: `tests/open_site_screens_follow_test.php`. Related: docs/memory/ui/open-screen-join.md, docs/memory/ui/open-screen-follows-assistant.md, docs/memory/core/form-left-open-hunt.md
