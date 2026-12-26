---
name: checkout-terms-return-period
description: The return sentence of the checkout's default Order Terms names the shop's own return period when the page is drawn: which of the two numbers, what it says without one, the token, texts kept
module: return_period, widgets_express_order
---

## Which number does the sentence name?
- The Express Order's default "Order Terms" window, "2. Cancellation and Refund": the days a buyer really has, `pg_return_period()['days']`, the longer of the law's and the shop's own ([[shop-return-period]]). Return requests are taken until that day, so naming the law's 14 days beside a shop's 100 would tell a buyer the time is over.
- `pg_return_terms_text()` (`includes/fn/return_period.php`) writes the whole sentence; the half about downloads is the same in each form.
- "The right to withdraw" is said only when the number is the listed law's own. A longer period of the shop and a country whose law is not listed say "you can return them within N days": that is the shop's promise, not a right.
- `days` 0 (no returns, and no legal period): no number, "the rights the law gives you apply", which is true wherever the shop is.
- Not `pg_return_period_told()`: it answers what search engines are told, -1 while the shop leaves its own period empty, although its buyers still have the legal days.

## When is it read?
- At each drawing, in the page's language, so a later change of the setting or of the shop's country shows at once. Before, the starter tree saved "within 14 days" into the page as text, whatever the shop had set (#20693).
- The starter tree (PHP and its JavaScript twin) binds the paragraph's text to `__return_terms`, a static token of `_eo_compute_static_tokens()`; the window drawn for a page without one calls the function.
- The canvas shows the shop's sentence (`sdDesign.siteWords.return_terms`); the binding list has it under "Checkout documents" as "Return sentence of the order terms". Taking the binding off leaves a text to write.

## Which texts stay as they are?
- A page designed before keeps its saved text, and so does a text the shop wrote: nothing is rewritten. To follow the setting, bind that paragraph to the token.
- The design templates and the designer's ready blocks have return sentences of their own, not read from the setting; they name no number of days ("Easy returns"), so none contradicts the shop's ([[ready-texts-return-days]]).
