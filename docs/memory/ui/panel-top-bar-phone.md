---
name: panel-top-bar-phone
description: Panel top bar (#header) on a phone: below 768px the mascot alone and the screen's name in a line below it, below 576px no quick note, below 390px no logo, why, the test that keeps it
---

## What does the top bar show below 768px?
- The menu button, the square mascot (the logo link `li.pg-brand-item`, its padding 4px) and the right hand cluster (search, quick note, settings, notifications, account menu, site link). The wordmark (`.pinegrap-logo-word`) and `.pg-navhead` (page title and description) are `display: none` in one `@media (max-width: 767.98px)` block beside the `.pinegrap-logo` rules in `assets/css/backend.src.css`.
- Below 390px a second block hides `li.pg-brand-item` too: the controls need 348px and the mascot 40 more, so a narrower bar would push the site link off it. The bar still overflows below 348px, as before the logo came back.
- Below 576px the quick note button (`ul.pg-quick-note-nav`, `ws_notes_quick_markup()`) is `display: none` too: its 44px pushed the mascot off the bar on a phone (owner's report #11187). Notes stay one tap away under My Notes in the main menu.
- From 768px up the full logo shows and nothing hides it.

- Page Design Studio prints no top bar; there these rules do not reach the controls in the main menu's drawer (`main-menu-drawer-top-bar.md`).

## Why these widths?
- 768 is where the full logo stops fitting: the old rule cropped the old lockup to a 14px sliver and the title to a few letters, which the owner saw as cut off, and asked for both to go at phone width (#4529). Since the new logo (owner, 2026-11-04, `ui/brand-logo.md`) a narrow place shows the square mascot, so the mascot came back where the bar has room. The panel's own 1024/1280 breakpoints are untouched.

## Where does a screen say its name on a phone?
- Below 768px a screen that passes a `heading` shows its name in one line under the breadcrumb strip (owner, poll 25, `workflow/decisions-made-product-145.md`; before, a list opened straight on its rows): `pg_header_phone_name()` in `includes/fn/output.php`, printed by `output_header()` after `$output_breadcrumb`. The heading's words alone as plain text, cut with an ellipsis; no description, count or popover (PW5, #12967).
- No line when the breadcrumb trail's last label is the same words (plain text, white space folded, letters as typed) or on a screen with no top bar (`bar_in_drawer`, Page Design Studio).
- It is an `h1.pg-phone-name`, `display: none` from 768px and shown below, while the bar's `.pg-navhead` h1 is hidden below 768px: one rank-1 heading shows at every width.

## What must a screen do because the heading is hidden?
- Anything shown only in the `heading` of `pg_page_shell()` is gone on a phone. A document's status badge is printed in the page too (#4529, from #4435): the cheque's fact card has a Status field (`erp_cheque.php`), the stock count (`erp_stock_count.php`) and the purchase order (`edit_erp_purchase_order.php`) a Status line above their content, the sales quote (`edit_erp_quote.php`) a line with status, signature, account and valid-until date (#5464). The heading badge stays for wide screens; the hiding rule is not touched.

## What does the Interface tour say about the bar on a phone?
- The bar step has two versions in `pg_tour_shell_steps()` (`includes/fn/tour.php`): `bar` ("The name of the screen you are on sits at the left of it…") with `when: not_phone`, and `bar_phone` (your things at the right, the screen's name the line just under it) with `when: phone`, below 768 px. Before, a phone read that the name sat in the bar, where it is not drawn (bug hunt, #13122).

## What keeps it?
- `tests/panel_header_phone_test.php`: the name line's markup, its trail case and media rules, the media blocks (quick note included), no rule hiding the logo item or the mascot outside them, the `pg-brand-item` class in `output_header()`'s markup (`includes/fn/output.php`).

Related: docs/memory/ui/main-menu-states.md, docs/memory/ui/bootstrap-6.md
