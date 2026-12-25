---
name: mail-link-thing-gone
description: What a link in an old e-mail shows when its product, campaign or event is gone: the web version answers 410 with a link to the site, the classic product page leads to the shop; what is left as issues
module: mail_link_gone
---

## What does the web version of a deleted campaign show?
- `view_email_campaign.php?r=<code>` says "This e-mail is no longer kept on our site, or its link is incomplete." with "Visit the site" and answers 410. It answered 200 with a "Go back" that does nothing in a tab opened from an e-mail.
- A deleted campaign takes its `email_recipients` rows with it, so its code cannot be told from a wrong one: one message for both, and for a plain text campaign.
- 410, not 404: a designed error page shows its own "page not found" block for a 404 instead of the message.
- A deleted body page does no harm: the body is stored with the campaign.

## And the e-mail about an event that was deleted?
- The event's dates are read from the calendar when the web version is opened. For a deleted event they are empty, and `pg_mail_web_version_event_note()` puts a note at the top of the e-mail, only when its text names an event date. Before, the sentence had a gap and PHP warnings went to the log.

## What does the product page show once the product is gone?
- Review requests and back in stock notices link to the product page. The classic page (`get_catalog_detail.php`) now says "This product is no longer in our shop, or its address is not complete." (404) or "This product is not on sale at the moment." (410), with "Continue Shopping" to the shop page, or "Visit the site" without one (`pg_catalog_item_gone_link_html()`). The designed page (Catalog Item View widget) shows its own message with the same link.
- The classic catalog page (`get_catalog.php`) keeps its older texts, as no e-mail links to it, except for a variant set with every variant off sale: that has the product page's sentence and link (`classic-product-page-set.md`).

## What does a buyer read whose Add to Cart was refused because the product went off sale?
- The refusal ("Sorry, Premium Gift Basket is not currently available."), once, in place of the page's own sentence and without "An error occurred:". The status stays: 410 or 404 on a classic page, 404 on a designed one.
- Classic: `pg_catalog_gone_answer_html($form, error(…))` takes the `catalog_detail` form out of the session. A plain refusal (`mark_error()`'s `$heading` false) is shown, a notice is shown above the page's sentence, any other error is dropped: "make sure you complete the selections" says nothing on a page without selections (a deleted product).
- Designed: the Catalog Item View widget draws its layout, Messages node included, before it knows there is no product, which used the refusal up unseen. It is read out first (`pg_catalog_refusal_pending()`) and marked again for the message area.
- The answer is marked personal for the page cache (`pg_page_cache_personal('message')`).
- Before #19538 the classic page printed the refusal on the next product opened.
- Not covered, the message still waits for the next product page: a product page made private (the visitor is sent to sign in), deleted or binned (the site's 404), as those answers never reach the product page's code.

## What is left?
- #18453: the review form is still drawn under the message.
- #18455: a page for members says an ended membership "could not be verified", without its date.

## What was read clean?
- The membership warning e-mail: its links are those of its own page; the starter's "Renew Now" opens a public order page, also after the membership ended.

`includes/fn/mail_link_gone.php` is loaded by the pages that use it, not by `functions.php`. Test: `tests/mail_link_gone_test.php`.

Related: docs/memory/commerce/product-review-request-email.md, docs/memory/commerce/back-in-stock-notices.md, docs/memory/platform/email-campaigns-hunt.md
