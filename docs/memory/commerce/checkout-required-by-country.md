---
name: checkout-required-by-country
description: The star and the required mark of the state and the zip code follow the address's country on every designed address form; a star written into a label's words stays
module: widgets_shipping_address, widgets_express_order
---

## When is a state required?
- Where the country has states, as the handlers ask it (`express_order.php`, `submit_order.php`, `billing_information.php`, `shipping_address_and_arrival.php`, `update_address_book.php`). For any other country the text box is shown, may stay empty and its label loses the star: `_pg_sa_state_controls()` when the page is drawn, `pg_sa_state_script()` on a country change.
- Before #19856 the browser held the checkout back until a buyer in Germany or France typed a state.
- The billing box's `data-pg-eo-req` mark (required again once "same as my shipping address" is unticked) is taken off with it. Tests: `tests/browser_filled_state_test.php`, `tests/checkout_zip_star_test.php`.

- The rows a checkout without address boxes draws itself keep the same rule (`_eo_state_row_html()`, PR #20446).

## When is a zip code required?
- The zip code box's star and mark follow the country the same way (#20072): "Zip Code *" stood on the form in the Emirates, where none is asked. The server draws it so already (`_pg_sa_zip_control()`, `_pg_sa_label_star()`; every address widget), for a page without scripts (#20243).
- The star itself comes from the design on the express checkout; the other designed address forms get it while they are drawn (`designer/member-required-marks.md`).
- Only a `<span>` that holds the star alone is hidden; a star written into the label's words stays, for the state and the zip code. The editor's "Add Recipient List Block" wrote it into the words until #20243: such a page keeps it until its label is changed.

## And the classic pages?
- `software.init_country()` (`frontend.src.js`) shows a star that is hidden in the markup: the classic checkout, My Account's address book and Update Address say it right.

Related: docs/memory/commerce/checkout-state-list.md, docs/memory/commerce/countries-hunt.md
