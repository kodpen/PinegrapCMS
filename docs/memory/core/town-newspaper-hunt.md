---
name: town-newspaper-hunt
description: Bug hunt of a town's newspaper on the web (#23170): paid notices, articles, members, newsletter groups, banners, a poll, feeds; one fault fixed, what read clean, what was left
---

## What was walked?
- A town's newspaper on a sandbox with the ERP and the page cache on, over the site, the API and MCP; only where one feature hands over to the next.

## What was fixed?
- The pictures of a paid notice stayed closed to readers: a list or record page filtered by Paid, the day sent, the reference code or another field of the record's own row showed the notice with a broken picture, and its share image and feed picture were missing. `get_file.php` now reads such a filter as the page does ([[designer-form-uploads-for-readers]]).
- The same rule called an order helper `get_file.php` does not load; `pg_form_payment_stands_sql()` is its short form ([[custom-form-fee-taken-back]]).

## What read clean, tried?
- A notice: unpaid not shown; shown on list, filters, page, feed, site map and search once paid and published; its last day inclusive; taken back 404; a changed title redirects and keeps its feed id.
- Money and the kept pages: payment recorded, undone and recorded again over MCP changes list, feed, notice and site map at the next request. A cancelled order takes the notice and its pictures off the site.
- Comments: held until passed, passed over MCP and seen at once; one sent from a page left open after the notice went is not kept.
- Articles: a correction over MCP shows at once; a writer who is deleted leaves the article and byline; a planned hour holds on list, page, feed and site map.
- Members: a membership folder sends a guest to sign in, refuses a member whose card ran out and one without a card, opens again on renewal; the site map leaves the article out.
- Newsletter groups: a reader in two parts of town is one recipient; one unsubscribed or never asked is none.
- Banners: a banner changed, added or deleted shows at once on a kept page.
- Poll: one member voting from twelve sessions at once leaves one record; guests are not told apart.
- ERP: invoices of notice orders; a cancelled order is refused one. The invoice of a paid order stays open and a cancelled order keeps its invoice, as `erp-order-paid-invoice-open.md` and `erp-order-cancel-and-refund.md` say.

## What is no fault but a missing feature?
- Free articles counted a month, a poll's public result, a count of banner views and clicks, a prepaid bundle of notices, renewal of a notice on the same record, pictures in the site map.

## What was left?
- No letter was sent: bounces, the unsubscribe link and a digest flow were only read in the earlier hunts ([[newsletter-hunt]]).
- The notices' map, banners invoiced for a month, a notice's receipt and return invoice in the ERP, an archive of ten years by its size, and many readers at once on election day.

Related: docs/memory/designer/magazine-month-hunt.md, docs/memory/designer/town-job-board-hunt.md, docs/memory/core/message-file-readers.md
