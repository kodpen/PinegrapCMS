---
name: request-lists-record-forms
description: pg_request_refuse_lists(): the record forms (ads, menus, calendars, currencies, fields, product groups, comments and more) that refuse a field posted as a list, and those that do not yet
---

## What does pg_request_refuse_lists() do?
- `pg_request_refuse_lists($liveform, $screen, $lists = array())` (`includes/fn/core.php`) names the posted fields that carry a list the form does not draw (`pg_request_unexpected_lists()`). For any, it adds the liveform error "Sorry, the value you entered for {names} is not valid." and goes back to `$screen` (below the software directory, with its query string) through `go()`. It returns when every field fits.
- It is called right after `validate_token_field()`, before `add_fields_to_session()` or any field is read: the screen redraws from the session, so a list must not reach it.
- `$lists` names the fields the form draws as lists, with their levels of keys, as for `pg_request_unexpected_lists()`.

## Which screens call it?
- `add_` and `edit_` of `ad`, `ad_region`, `auto_dialog`, `calendar`, `calendar_event_location`, `contact_group`, `container`, `currency`, `email_campaign_profile`, `field`, `key_code`, `login_region`, `menu`, `menu_item` and `product_attribute`; their shared forms are `includes/forms/<record>_form.php`.
- `edit_comment.php`, `add_gift_card.php` and `edit_form_item_view.php`; `add_` and `edit_product_group.php`, which name the lists they draw (`products`, `selected_images`).
- Edit Field tells its refusal on the fields list: the screen drops a message that comes with no typed values.
- Not yet: the screens of #23514 (calendar event, cart quote, featured items, submitted form, supplier feed, markets, calendar feed, address book).
- None of the others draws a list, so the screens pass no `$lists`. The product attribute options travel as JSON in the hidden `options` field.
- The edit screens go back to `?id=` with the id the screen checked (`$id`). Edit Ad and Edit Ad Region keep `send_to`; Edit Menu keeps `from` and `send_to`; Create and Edit Menu Item keep them too (the create screen goes back to `?menu_id=`).

## Why refuse?
- A TypeError and a 500 page on the campaign profile and form field screens before #23507.
- Why (PR #11095): a field posted as a list (`name[]=x`) logged "Array to string conversion" and saved "Array" as the name of a contact group, login region or menu. Posting every create and edit form with each field as a list found it.
- Refused, not read as not given: these saves write the fields they read, so a field taken as not given would be saved blank. The settings saves refuse a list for the same reason (`ui/settings-invalid-vs-error.md`).
- A list field added to one of these forms needs its name in the screen's call, or every save of that form is refused.

## Tested?
- `tests/request_refuse_lists_test.php`: the helper returns when every field fits; each screen calls it after the token and before its first read or session write, going back to itself; the screens and their form files draw no `name="x[`.
- Where a list counts as not given instead: `core/request-parameter-arrays.md`.
