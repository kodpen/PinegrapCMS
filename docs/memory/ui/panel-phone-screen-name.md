---
name: panel-phone-screen-name
description: Below 768px a screen names itself in a line under the breadcrumb strip (pg_header_phone_name()), its back arrow on that line; what the hidden bar heading asks of a screen; the tour's phone step
module: output
---

## Where does a screen say its name on a phone?
- Below 768px a screen that passes a `heading` shows its name in one line under the breadcrumb strip (owner, poll 25, `workflow/decisions-made-product-145.md`; before, a list opened straight on its rows): `pg_header_phone_name()` in `includes/fn/output.php`, printed by `output_header()` after `$output_breadcrumb`. The heading's words alone as plain text, cut with an ellipsis; no description, count or popover (PW5, #12967).
- No line when the breadcrumb trail's last label is the same words (plain text, white space folded, letters as typed) or on a screen with no top bar (`bar_in_drawer`, Page Design Studio).
- It is an `h1.pg-phone-name`, `display: none` from 768px and shown below, while the bar's `.pg-navhead` h1 is hidden below 768px: one rank-1 heading shows at every width.

## Where is the back arrow on a phone?
- On the name line, before the name: one row, the arrow a 44px target at the left, the name cut with an ellipsis (owner 2026-12-04, poll 32, message 424, #13284). Before, the arrow took the breadcrumb strip's row (36px) and the name a second row under it.
- `pg_header_phone_name()` gets the arrow (`$back`) and returns `div.pg-phone-head` holding the arrow and `h1.pg-phone-name`; the row is `display: none` from 768px. The strip's copy gets `pg-backbtn-wide`, and a strip with no trail and no `back` link `pg-breadcrumb-wide`: both `display: none` below 768px. One copy shows at any width, so Tab reaches one arrow, before the name.
- No name line (the trail ends in the same words, no top bar): the arrow stays in the strip. No arrow: the name line as before. The trail is not changed; nothing changes from 768px up.
- A Workspace view's arrow (`viewBack()`, `workspace.js`) moves into the same row below 768px: `ui/workspace-view-back-arrow.md`.

## What must a screen do because the heading is hidden?
- Anything shown only in the `heading` of `pg_page_shell()` is gone on a phone. 
- A document's status badge is printed in the page too (#4529, from #4435): the cheque's fact card has a Status field (`erp_cheque.php`), the stock count (`erp_stock_count.php`) and the purchase order (`edit_erp_purchase_order.php`) a Status line above their content, the sales quote (`edit_erp_quote.php`) a line with status, signature, account and valid-until date (#5464). The heading badge stays for wide screens; the hiding rule is not touched.

## What does the Interface tour say about the bar on a phone?
- The bar step has two versions in `pg_tour_shell_steps()` (`includes/fn/tour.php`): `bar` ("The name of the screen you are on sits at the left of it…") with `when: not_phone`, and `bar_phone` (your things at the right, the screen's name the line just under it) with `when: phone`, below 768 px. Before, a phone read that the name sat in the bar, where it is not drawn (bug hunt, #13122).

## What keeps it?
- `tests/panel_header_phone_test.php`: the name line's markup, its trail case, its media rules, the arrow's row and the Workspace's `viewBack()` placing.

Related: docs/memory/ui/panel-top-bar-phone.md, docs/memory/workflow/decisions-made-product-145.md
