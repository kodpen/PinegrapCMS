---
name: welcome-page-confirm-link
description: The designer's line on a welcome e-mail page without the "Confirm my address" link, its "Add the link" button, and the one rule for "the layout carries the link" (#20667)
module: confirm_address
---

## What does the Account E-mail widget's panel say?
- On a welcome page whose layout does not carry `__confirm_address_url`: `New members do not get the "Confirm my address" link from "{page}" yet.` and the button "Add the link" (`_swConfirmLinkLine()`). Symptom it answers: a page designed before the link existed sent its welcome without it and nothing said so.
- The link is never added at sending nor by an upgrade step: a page goes out as it was designed.
- The welcome e-mail picker of the sign-up widgets (`_swAccountEmailRow()`) says the same sentence when the picked page is open in the design and its layouts are loaded; otherwise its older hint stays. It makes no server call for that.

## When does a layout carry the link?
- `pg_account_email_layout_confirms()` (`widgets_account.php`) and its twin `_swAccountEmailLayoutConfirms()` (`style_designer.src.js`): bound to an element, or written as `^^__confirm_address_url^^` in a text or attribute, in a part the welcome draws. Not in a part under another condition, in the main loop, or named only by a condition (`show_if`).
- One table holds both: `tests/fixtures/designer/account_email_confirm_layouts.json`. A change to one side changes the other and the table.

## When is the welcome e-mail secret?
- `pg_account_email_confirm_secret()`: a link was made and either the drawn body holds its token in any form, wherever on the page it stands, or the layout carries the link. The body alone is enough, so a link outside the widget is covered too. The widget notes the layout's answer in the `layout` object of its render context.
- The token is stored only when the body holds a working link (`pg_account_email_has_link()`), as before.

## Which page is the welcome?
- `_swAccountEmailIsWelcome()`. The widgets of the design say what the page is sent as: chosen as a welcome, it is one unless all it draws is a password reset part; chosen only as a reset, never.
- No widget of the design names it: a part under `is_welcome` makes it one; a part under `is_password_reset` or a set password link does not; any other content does (a reset is sent only with that link).
- Pages of the design not opened yet have their widgets loaded first (`_swDetailHintLoad()`); no line is shown until then.

## Where does the button put it?
- `_swConfirmLinkPlace()`: after the last link of the welcome part, of the whole layout when it has none; without a link, at the end of that part. Never inside a paragraph, a list, a row or wrapper of links, or an element with its own condition: after it instead.
- The starter layout and the button build it with `_swConfirmAddressBlock()`. It is one undo step; the block is selected and scrolled to; nothing is saved until the page is.

## Tests?
- `tests/welcome_page_confirm_link_test.php` (Node runs the designer's functions).

Related: docs/memory/core/confirm-my-address.md, docs/memory/designer/account-email-pages.md
