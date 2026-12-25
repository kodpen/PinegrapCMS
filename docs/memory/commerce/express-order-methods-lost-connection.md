---
name: express-order-methods-lost-connection
description: Classic Express Order page, shipping methods after a failed request (#19481): the same address is asked for again, the page says so, an answer for an older address is not drawn
---

## Which script is it?
- `software.init_shipping()` in `frontend.src.js` and its hand-kept twin `frontend.min.js`, printed by `get_express_order.php` for each recipient. The designed Express Order page has a script of its own (`includes/fn/widgets_express_order.php`) with the same rules: `express-order-widget-methods-last-address.md`.

## What happens when get_shipping_methods fails?
- The methods of the earlier address are taken off the page and the recipient's message box says "The shipping methods cannot be read now. They will be asked for again when there is a connection."
- The address counts as not asked for. It is sent again when the browser reports a connection (`online`), when the buyer leaves a field of the address, changed or not, and every 10 seconds while the request finds no server at all (status 0). An answer of the server with an error status is not repeated by the clock.
- Before, `old_request` was set before the answer and nothing handled a failure: the same address was never asked for again, no method could be chosen and nothing was said.
- The sentence is a key of the `translate` map in `get_page_content.php`: a site page's scripts know only the texts of that map, any other is shown in English.

## Which answer is drawn?
- Only the one of the last request (`request_number`). An answer, or a failure, of an earlier one is dropped, also when the address was changed while the old methods were fading out, and when the address is no longer complete.
- Before, the answer that landed last was drawn: on a slow line the first address's methods and cost could stand under the second address.

## What does the total show meanwhile?
- The last shipping cost the page knew; it follows when the methods are read. The server works the cost out again when the order is sent.

Tests: `tests/express_order_methods_retry_test.php` (both twins under Node).

Related: docs/memory/commerce/express-order-overview.md, docs/memory/core/important-files-and-js-twins.md
