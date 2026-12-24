---
name: address-book-remove-asks
description: The Address Book's Remove link asks before it deletes: a dialog on the page, the server's own question page for an old or designed link, deletion by POST only, and a notice that names the address
module: widgets_account
---

## What happens when a member taps Remove on a saved address?
- The page's own dialog asks, naming the address. With scripts off, or from a link without the dialog, `remove_recipient.php` draws the same question on a card of its own. Only its POST, with the session token, deletes.
- Before, the link deleted at the first tap (a GET) and nothing said what had gone; the built-in My Account layouts asked with the browser's box.
