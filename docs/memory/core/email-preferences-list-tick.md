---
name: email-preferences-list-tick
description: E-mail Preferences: a list ticked switches the campaign opt-in on, the first box cleared stops every list; the deciding function, the preferences_drawn field, the doors
module: email_preference_lists, form_subscription
---

## Why was a ticked list never mailed?
- A campaign to a mailing list asks for `contacts.opt_in` = 1 and the list's row. The page saved a list ticked beside an empty first box, said it was saved, and nothing came (#19688, PR #19733).
- Owner (2026-12-24): a tick on a list counts as consent (`workflow/decisions-made-product-330.md`).

## What decides now?
- `pg_email_preferences_answer()` (`includes/fn/email_preference_lists.php`, pure). A list ticked that did not stand ticked: `opt_in` 1. The first box cleared: 0, and 0 for every list shown. The first box left empty with no new tick: 0. The first box not drawn: a new tick is a yes, anything else leaves `opt_in` alone.
- The save decides, never the script: `pg_email_preferences_script()` only shows it (a list ticks the first box, the first box cleared greys the lists). It presses the label, as some themes draw a tick from their own click handler.
- Lists are drawn unticked while `contacts.opt_in` is 0 (`pg_email_lists_drawn()`): their mail does not reach the person, and a tick is then always new. They are always visible.

## What is the hidden field preferences_drawn?
- `opt_in:0,contact_group_35:1`: the boxes the page really drew and which stood ticked, read from the rendered layout (`pg_email_preferences_drawn_in()`), so a site's own layout without the first box or a list answers nothing for it.
- The save compares with it, not with the database: a form sent twice, or again after Back, would read its own first save and take the lists still ticked as new, which subscribed a person who had just left.
- `address:<16 hex>`: a digest of the address the page was drawn with. A member's save that posts that address back leaves the account's as it is. Before (#22890), a page left open in another tab while the address was changed put the old one back with the tick of one list, on the account, its username and the contact, and later mail went there.
- A page drawn before the field has none: then the stored state and `pg_controls` count.

## What do rows from before do?
- No update changes them. A list at 1 beside a contact at 0 is drawn unticked; the next save writes what the person sees: ticked, both 1; left alone, the list 0.

## Which doors follow the rule?
- The widget, the classic page (system, own layout, default card), a guest's signed link, a member's single opt-in form (`form-single-opt-in-resubscribe.md`), the double opt-in confirmation (`form-double-opt-in.md`).
- Not: Edit Contact, Edit Contact Group, imports, the API, assistants, Workspace flows, groups joined by a purchase or a registration: no tick of the person's own. Registration, membership and checkout draw the opt-in box itself and no list.
- A guest's newsletter form makes a new contact that starts at 1, as before.

## What else changed on the page?
- Nothing in a list's text. It is shown under or beside the list's name on both layouts, escaped, as 2026.4.10 showed it and as the box's label on the contact group says; #19733 had hidden it (architect 2026-12-28, #22657).
- A list without a text leaves no line, in an older tree that holds `^^__group_description^^` with no condition too (`_pg_email_preferences_drop_text()`). Row flag: `group_has_description`.
- The shipped designs make their list with one text for the customer, "Our news by e-mail. You can leave this list at any time."; a list already on the site keeps its own.
- The notice names the lists that were switched on together with campaign e-mails.

Tests: `tests/email_preferences_list_tick_test.php`.

Related: docs/memory/core/consent-log-writers.md, docs/memory/core/email-address-moved.md
