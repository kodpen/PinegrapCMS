---
name: address-book-remove-asks
description: The Address Book's Remove link asks before it deletes: a dialog on the page, the server's own question page for an old or designed link, deletion by POST only, and a notice that names the address
module: widgets_account
---

## What happens when a member taps Remove on a saved address?
- The page's own dialog asks, naming the address. With scripts off, or from a link without the dialog, `remove_recipient.php` draws the same question on a card of its own. Only its POST, with the session token, deletes.
- Before, the link deleted at the first tap (a GET) and nothing said what had gone; the built-in My Account layouts asked with the browser's box.

## How does the dialog find the links?
- `pg_address_book_remove_dialog()` (`includes/fn/widgets_account.php`) prints one native `<dialog>` and a click listener on the document for every link to `remove_recipient.php` whose `id` it knows, so a site's own template or layout (`^^__recipient_remove_url^^`, `$recipient['remove_url']`) asks without a change. The click is taken in the capture phase: a stored layout's own `confirm()` does not ask a second time.
- The Address Book widget prints it outside its own form; `get_my_account.php` after the layout. A page without an address prints none.

## What of an old link, one with a token in it?
- It opens the question; the token in the address is not read. The link carries none any more (`pg_address_book_remove_url()`), the question's POST does. A signed-out member signs in first and comes back to the question.

## Which name does it give, and where is the notice?
- `pg_address_book_label()`: the name it is saved under, else the person, the company, the first line, the city.
- The notice "{var:1} was removed from your address book." goes to the form `update_address_book` when the link names a page to come back to (`send_to`), else to `my_account`. It is printed as HTML, so the name is escaped.

## What of an address a subscription goes to?
- The question and the notice name it and say its next deliveries go to the first order's address again: `docs/memory/commerce/subscriptions-address-my-account.md`.

## Is the question page readable without scripts in a dark system?
- Yes, by the secure page itself: `docs/memory/ui/secure-screens-without-script.md`.
