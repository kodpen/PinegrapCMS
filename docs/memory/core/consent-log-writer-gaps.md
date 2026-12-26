---
name: consent-log-writer-gaps
description: What the e-mail consent log writers leave unrecorded or record unasked (custom layouts without the box), what was run against them, open questions for the owner (PR #1581)
---

## What writes no row?
- Question not shown: provider sign-up, a checkout that hid the box, a widget without the control (an existing contact keeps its `opt_in`, a new one starts 0: `opt-in-not-asked.md`); a form, an affiliate sign-up or a campaign's typed address that did not ask (the new contact starts 0, marked: `new-contact-keeps-opt-out.md`), retrieve-order resets. POS sales are staff writes.
- A checkout while staff are ghosting: the order's contact (or a new one) takes the staff member's answer, and the log adds no row, so it can differ from `contacts.opt_in`. Nothing in the tree sets `$_SESSION['software']['ghost']` today.
- A signed-in buyer whose card is not updated: the contact keeps its old `opt_in`, so the log does too.

## Which refusals were never asked?
- Not a registration or membership entrance whose layout draws no box: its form posts `opt_in_displayed` "true" only when the rendered layout holds a control named `opt_in`, '' otherwise, and '' counts as not asked (`pg_layout_opt_in_marker()`, `pg_sign_up_opt_in_asked()`; `opt-in-not-asked.md`). Before, every post without `pg_widget_id` counted as asked.
- Not a designed custom form that no longer draws its `opt_in` field (a deleted field with answers is kept): the widget posts its id in `opt_in_not_drawn`, and without a value the contact is not written (`pg_form_opt_in_undrawn()`). Before, an empty value was saved as a refusal.
- Not a classic custom form whose own layout leaves the `opt_in` field out (#20408): `pg_form_opt_in_undrawn_marker()` names it in the same `opt_in_not_drawn`. Before, the contact got 0 and a `refused` row.
- Not the checkout: billing information and express order look at the rendered layout and post `opt_in_displayed` '' where it has no `opt_in` control (`pg_layout_opt_in_marker()`); before, each such order counted as a refusal. '' and not 'false', which writes `orders.opt_in` 1. A box a layout adds by script counts as not asked: its tick is not written.
- Rows written before that cannot be told from real refusals. Step 5 must not take such rows as answers.

## Was it run?
- Tests: `tests/privacy_test.php`, `member_opt_in_test.php`, `express_order_opt_in_test.php`, `checkout_opt_in_consent_test.php`.
- Sandbox, both entrances with a layout with and without the box, a box added by script, the system and the generated layout, new and subscribed address, a post without the marker; the custom form widget with and without its box.
- Sandbox (MariaDB, legacy screens, hand-built widget posts): the sign-up, preferences, one-click and custom form legacy paths, repeated answers and their no-row paths passed.
- One-click (sandbox): the refusal carries the account and its contact, or the contact with user 0; a repeated POST adds none; a later unticked address change, signed in or at membership activation, adds none; re-ticking adds one `granted` `account` row.
- Not run: the checkout writer (tests only), social sign-up, rendered designed widgets, gateway returns, order_history_retrieve_order.php, profile, quick save, affiliate, POS, double opt-in. The legacy preferences screen's first save writes a refused row per open list shown.

## Open for the owner?
- Boxes start ticked (registration, membership, widgets; checkout from `orders.opt_in` DEFAULT 1): untick?
- A signed-in buyer whose card is not updated (every member on a designed express order without an `update_contact` control, the default tree included) keeps the old `contacts.opt_in`, so a refusal there is neither stored nor logged: write an asked answer to the contact anyway? (asked, poll 570)
- Contacts a form, an affiliate sign-up or Create Campaign made at the column's 1 before PR #19764 have no row: step 5 must not push them to İYS as consent.

Related: docs/memory/core/consent-log-writers.md, docs/memory/platform/sms-and-iys-rules.md
