---
name: bought-access-shown
description: Where a buyer reads about bought access: a file names the day it ended and the order, the Account widget lists it, the Membership widget links one by member number
module: order_access_account, membership_link, widgets, widgets_account
---

## What does a file say when the access to its folder has ended?
- What a page of the same folder says: the day the access ended and a link to where it is bought again, the order that sold it or the product's page (`get_file_ended_message()` in `get_file.php`: `pg_order_access_ended_told()`; a members' file `pg_membership_page_ended_message()`). Before #18767 a file only said that access was denied (#18620).
- Only the signed-in visitor whose own access it was reads the day and the order. Everybody else keeps the general sentence.
- A file whose folder is ordered already and not open yet (a pre-order before its day, a transfer that has not arrived) says what its page says: "You have ordered this already, and it is not open yet.", the product and when it opens. Page and file ask one reader, `pg_order_access_ordered()`. Before #24157 the file offered the product for sale again.
- A folder closed by a skipped delivery of a subscription: the reason and the payment that opens it again, no link to buy (`subscription-skipped-month-closes.md`).
- A file fetched as part of a page (picture, script) keeps the general sentence: nobody reads it there.
- `get_file.php` loads neither `functions.php` nor `forms.php`; `includes/file_access_ended.php`, loaded only on such a refusal, carries guarded copies of the few helpers the messages call, and loads `contact_number_since.php`: without it every account with a contact got an empty 500 (#24111).
- It loads `translate.php` too: without it every refusal that named a product on sale was an empty 500 (#24157). Its test stubs none of the messages' own functions, so that one that is not loaded shows. A test account there needs a contact.

## Where does a designed account page list the access an account bought?
- The Account widget lists it with its last day, as the classic My Account page does (`pg_order_access_bought()`, #18621). No designer element is needed.
- `pg_acct_place_bought_access()` puts it right after the order history (after the box, when that box is shown with orders alone), also when that history is empty; the subscriptions stand before it and the store credit after it (`my-account-subscriptions-placed.md`). A page without an order history gets it before the devices and other account sections, if the widget links to the profile or the password page.
- Any other Account widget, such as the greeting of a page header, shows nothing. A Preview's sample account and an account that bought nothing show nothing either.

## What does the designed Membership widget show a signed-in account?
- The member number form of the classic Membership Entrance page (`membership-by-member-number.md`), unless its membership is running. A staff account and a Preview do not see it.
- It posts to `membership_entrance.php` with `return_to`, the widget's own page. Every answer comes back there if that is a local address (`pg_safe_redirect_path()`); any other address leads to the classic page.
- The page's Messages block prints the answer: the refusal is one sentence whatever the reason; the try limit answers with a redirect, not the classic page's 429.
- After linking, the visitor goes on to `send_to`, else stays on the page with the widget's confirmation message.
