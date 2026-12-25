---
name: express-order-widget-methods-last-address
description: Designed Express Order page, shipping methods: only the answer of the last request is drawn, and an address whose methods could not be read is asked for again (#19539)
module: widgets_express_order
---

## Which answer is drawn?
- Only the one of a recipient's last request (`methodSeq` in the script of `_eo_render_widget_js()`). A changed address drops the answers on their way at once, before its own request leaves. Before, the answer that landed last was drawn: another address's methods and cost.

## What happens when the methods cannot be read?
- The page says "The shipping methods cannot be read now. They will be asked for again when there is a connection."
- The same address is asked for again when the browser reports a connection (`online`), when a field of the address is left, and every 10 seconds while no server is reached. An answer that cannot be read (an error page) is not repeated by the clock.
- Before, it was asked for again only when a field changed.
- The classic page has the same rules in a script of its own (`software.init_shipping()`).

Tests: `tests/express_order_widget_methods_retry_test.php`.

Related: docs/memory/commerce/express-order-code-with-purchase.md
