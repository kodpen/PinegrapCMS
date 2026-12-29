---
name: request-fails-silent-hunt
description: Bug hunt of background requests that fail while the screen does not say so (2026-12-29, PR #23486); the nine places mended, the pg-send-lost event, what read clean, what was left
---

## What does a script do when its request fails?
- It frees the button, puts back the state it had drawn, keeps what was typed and says a translated sentence where that screen says its messages. "Not read" is never drawn as "empty".

## What is `pg-send-lost`?
- An event `frontend.src.js` (comment like, own comment's edit and delete, "Show more comments") and `pg_record_like.js` send on `window` when a request got no answer. `pg_send_once.js` hears it, cancels it, asks the site with a HEAD and then calls `detail.go` (the site answers: the plain form or link, as before) or `detail.stay` (no answer: the page stays and the offline line shows at the foot of the window).
- Why: the plain way led to the browser's own error page, and what was typed was lost.
- A page without `pg_send_once.js` goes the plain way at once.

## What was mended?
- Product page: a late or failed answer left the description of another colour.
- Product form: a custom form list that was not read showed empty fields and the save emptied the stored ones; the stored ones are kept (`product_submit_form_kept_field()`).
- Older dashboard: a card order not kept is said (`pg_widget_order_failed()`).
- Pick waves: `send()` shows the server's sentence or the panel's, never the browser's English error.
- Chat page: a conversation that could not be opened says so.
- ERP invoice form: a barcode not read is not "unknown barcode"; an account's terms that were not read are said.
- Express checkout: the instalments of the card before do not stay when the new ones fail, and the same card asks again (`instFailed()`, one for both copies).
- Designer: a page built from a document says how many pictures were not stored; the Shared and System lists that were not read are not drawn empty (`_sharedListRead()`).

## What read clean?
- Designer: rename, delete, convert, save, page type, designer files.
- Panel: File Manager, submitted forms, users, menus, email campaign, inventory by barcode, list inline edit, settings window, order and offer forms, account form, contact import, translations, e-document test, till book, account statement.
- Site: shipping methods, delivery date, inline region save, booking, wishlist, site chat, passkeys, course, article vote.

## What was left?
- Classic `check_installment()` (`frontend.src.js`, custom layouts only) keeps the plans of the card before on a failed answer.
- Previews of an import and counts beside a filter say nothing when they fail; nothing is written there.
- Not read: the `workspace*.js` sources in detail, the image editor, `pg_assistant_*.js`, `pg_day_close.js`.

## How is it tried?
- `tests/request_failure_said_test.php` runs the source functions in Node with failing requests; on a sandbox Playwright's `route.abort()` and `route.fulfill()` (500, a sign-in page, a refusal in JSON).

Related: docs/memory/commerce/buyer-on-a-train-hunt.md, docs/memory/core/pressed-twice-hunt.md, docs/memory/designer/record-likes-page.md
