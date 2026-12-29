---
name: return-address-send-to
description: send_to of the Sign in, Forgot password, Sign up and Log out links: one return address, never a nested one (pg_visitor_return_url()); the 301 of old nested addresses of membership pages
module: return_address
---

## Which send_to does a visitor link carry?
- Architect (2026-12-23): the membership pages (sign in, forgot password, set password, registration entrance, membership entrance) link to one another with the `send_to` they were opened with, as it came, or with none; never with their own address. A widget with a next page of its own still passes on the address the visitor came with (#18209).
- On every other page the return address of a sign-in, registration or sign-out link is the page's address without its own `send_to`. The Form List View's item links keep the same rule ([[form-list-send-to-nesting]]).
- `includes/fn/return_address.php`: `pg_visitor_return_url($fragment)` answers both, `pg_url_with_send_to($url, $send_to)` adds it (nothing for `''`), `pg_url_without_send_to($url)` strips. A new link or redirect to a sign-in page uses them, never `urlencode(get_request_uri())`.
- One exception to a sign-in, registration or membership widget's own next page (architect, 2026-12-24): the visitor an order's address or a page refused goes back to it (`pg_order_sign_in_return()`, `commerce/order-mail-button-account.md`); every other sign-in keeps the widget's page.
- The part after `#` is known to the browser alone: `includes/sign_in_fragment.php` adds it to `send_to` on the sign-in page (#23431).
- Panel links of the staff (`edit_….php?…&send_to=…`) and a posted form's hidden `send_to` are not such links.

## Why?
- The sign-in widget gave its Forgot password link the page's own address, its query included, and the classic pages did the same. Every hop between two pages gave a new, longer address, the language switcher multiplied them, and crawlers walked them until the site's database ran out of connections. `rel="nofollow"` did not stop them.

## What happens to a nested address made before?
- A GET for a membership page whose `send_to` is a membership page again gets a 301 to the same address with the first return address behind it that is no membership page, that one's own `send_to` dropped, or with no `send_to` when there is none (`pg_membership_redirect()`). Other parameters stay (`k` of a reset link, `allow_guest`).
- `router.php` asks before the page cache, the lookups and the session; `init.php` asks for the screens of the software directory, which run without the router. At most two queries besides the language prefixes; none without a `send_to`.
- Each address taken out passes `pg_safe_redirect_path()`; 20 levels are read and an address over 2,048 bytes is dropped. The answer names no membership page, so there is never a second redirect. A POST is never redirected.

## Which page is a membership page?
- `pg_page_is_membership()`: a page of one of the five classic types, a page with one of the five widgets, or `index.php`, `forgot_password.php`, `set_password.php`, `registration_entrance.php`, `membership_entrance.php`; in every language directory and in a subfolder install.
- Not the home page, nor a page that carries the sign-in form beside what the visitor came for (checkout, cart, account, comments, booking …, the list in the function): a sign-in returns there. A new widget of that kind joins the list.

## Where do the checks live?
- `pg_safe_redirect_path()` is in `includes/fn/request_scheme.php`, as the router runs it without `functions.php`.
- `tests/return_address_test.php`: hops from every page stay bounded; encoded, doubly encoded, broken and foreign values.
