---
name: short-link-closed-destination
description: A short link to a page, file, product or address of this site the visitor may not open: what it answers, where it asks, when the visit counts, the line on the link's screens
module: short_link_answer
---

## What does a short link answer for a destination the visitor may not open?
- A short link answers for a destination the visitor may not open as that destination's own address does. Architect (2026-12-24), for every answer code and for a link made by hand, by import and over the API.
- The sign-in comes with the link's own address as the return address, its query kept; after it the visitor goes on to the destination. A 403, 404 or 410 is answered at the link's address.

## Who decides that the visitor may open it?
- The script of the destination's own address, never a second rule. `router_short_link_answer()` asks `pg_short_link_destination_check()`; when something is left to ask it keeps the answer (`pg_short_link_answer()`) and runs `get_page.php` or `get_file.php` with the destination's name and query.
- They call `pg_short_link_answer_open()` where their checks are behind: it counts the visit, spends a one-time link and sends the visitor on (`private, no-store`).
- A new check in one of the two scripts goes above that call. A new page type with a sign-in of its own goes on `pg_short_link_asking_page_types()` (a test compares it with the switch in `get_page.php`).

## Which destinations are sent on without asking?
- A page of a public folder that is not archived and whose type asks nothing; a plain file of a public folder; an address outside the site, the home page, another short link, an address nothing answers. These redirects are what they were, headers too.
- A product, a product group, a record (`/blog/<name>`, `?r=`) is known only once the page is drawn: the page is drawn, and sent on from when the status is below 400. The session is given back as it was, and no view, visit or experiment is counted for that drawing.

## How do * patterns ask?
- They are tried where a page is about to answer 404, too late to run another page. The visitor is sent to the same address with `pg_link=<id>`, for which the router takes that pattern. One more 302, only when the destination is not open to everybody, or is a product or group.
- What follows an open page's name in a typed address (`/blog/$1`) is not asked: the visitor sent it.

## When does the visit count?
- When the destination let the visitor in: somebody who got the sign-in, a 403 or a 404 has not used up a one-time link nor counted on a timed one. Before #19846 a one-time link was spent by the visit that got the sign-in and was closed after it.

## What do the link's screens say?
- "This destination is not open to everyone: visitors are asked to sign in first." under the page or file field (`asks_note` of `pg_picker_field()`, turned by `pg_picker.js` at every pick) and under a stored address of this site: Create / Edit Short Link and the File Manager's window. Nothing for a public destination or one in the Recycle Bin.

Tests: `tests/short_link_closed_destination_test.php`.

Related: docs/memory/platform/page-number-in-request.md, docs/memory/platform/short-link-redirects.md, docs/memory/platform/short-link-once-timed-hunt.md, docs/memory/ui/short-link-shared-form.md
