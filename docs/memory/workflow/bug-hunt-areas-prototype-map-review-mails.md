---
name: bug-hunt-areas-prototype-map-review-mails
description: Bug hunt of the Prototype view's map read (includes/fn/prototype_map.php) and the approver's review mails (prototype_review_mails.php) on 2026-12-08: two faults fixed, what read clean, what was left
---

## What was hunted?
- The map read behind the Prototype view (`designer/prototype-map-read.md`): the request's limits, hidden pages, menu and region links, which items are visible; and the answer mail and "Answer by" reminder to a link's approver (`designer/prototype-approval-mails.md`).
- Files: `includes/fn/prototype_map.php`, `includes/fn/prototype_review_mails.php`, `tests/prototype_map_test.php`, `tests/prototype_review_mails_test.php`.

## What was fixed?
- A menu item linking a page whose name holds `?`, `#` or `%` (a page save replaces only spaces and `&`) got the href `PATH . name` unencoded, so the name read back was cut (`faq?` read as `faq`) or changed, and the Prototype view marked the menu link broken. The href is now encoded as the site prints a menu link (`encode_url_path()`). Test: `test_prototype_map_menu_link_encodes_page_name`.
- For a role 2-3 operator, a link written in the old format (`/pages/staff`) to a page of a folder hidden from them was marked broken ("Page not found") instead of "A page you cannot see": `pg_proto_map_visible()` took the part before the first slash (`pages`) as the page name. It now strips the old prefix first (`pg_link_old_address_name()`), as the router and resolver do. Test: `test_prototype_map_visible_old_address_is_hidden`.

## What read clean?
- Request limits: strings only, once each, length and count caps; page ids as whole numbers above 0.
- Menus: printing order, a hidden page's item without href and page id; a deleted page's item without href; no parent loop can be reached from the top.
- `hidden_ids` for page-id links: a hidden page answered by id only.
- Mails: the answer mail's due check before the hourly counter; the reminder's once-a-day claim, 09:00-20:00 window, tomorrow's date, expired and revoked links skipped; undecided pages counted only among pages the link shows; the `bundle_id` column exists wherever the approval columns do (both added earlier in 2026.11.0, bundle first).

## What was left, and why?
- A home page in a folder hidden from the operator keeps its id in `maps.home_page_id`, so a link to `/` reads as that page. Rare and tells only an id; changing it needs the twin to mark `''` hidden too.
- A common region's hrefs come back as written, a hidden page's name included. Regions carry no folder access of their own; whether a role 2-3 operator may already read that content elsewhere was not checked, so it was left for an architect question if it matters.
- The answer mail may count an answer an earlier mail already told of, as `bug-hunt-areas-prototype-approval.md` recorded.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/prototype-map-read.md, docs/memory/designer/prototype-approval-mails.md
