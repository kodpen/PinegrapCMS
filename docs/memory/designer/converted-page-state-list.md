---
name: converted-page-state-list
description: State / Province on a converted billing, shipping address, account profile or address book page - the classic pair of controls, each with its own label, switched by the inline style
module: widgets_shipping_address
---

## Why could nobody choose a State / Province on a converted page?
- A classic layout writes the state twice: a text box and a pick list, each with a label of its own, the list and its label with `style="display: none"`. The classic page's script (`init_country()` in `frontend.src.js`) shows one pair and hides the other.
- The converter keeps that style. The widget took only the `hidden` attribute off the list, so it stayed away for a country with states, and a theme whose fields are `display: block` showed the text box that posts nothing (the shop theme of the starting sites).

## How is it drawn now?
- A pick list whose inline style is `display: none` alone tells `_pg_sa_state_controls()` that the pair is classic's. `_pg_sa_pair_show()` gives the unused control and its label that style and takes it off the other two; the list carries `data-pg-sa-pair`, by which `pg_sa_state_script()` goes on with it when the country changes, and no label is moved from one control to the other.
- It is decided at the draw, so a page converted earlier is right too. A list without the style (the starters, `pg_sa_state_list_fit()`) works as before.

## Where was it tried?
- 2027-01-02, both starting sites, classic beside converted, a signed-in person: two billing pages, the shipping address, the account profile and the address book, each sent with US, AE, Türkiye and US again: the same control and label seen, the same height, the same state and country stored.

Tests: `tests/shipping_address_widget_test.php`, `tests/browser_filled_state_test.php`.

Related: docs/memory/commerce/checkout-state-list.md
