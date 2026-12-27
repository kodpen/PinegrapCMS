---
name: region-asks-the-pages-right
description: A classic System region that draws another page asks that page's right to view; who may not see it gets nothing there; e-mails, page cache, the Site Health tile "Regions of Closed Pages"
module: region_right_status
---

## What does a System region that names another page ask?
- Owner (2026-12-26): every classic System region that names another page (`<system>name</system>`) asks that page's right to view, with no mark for old and new: a page's folder says who sees it wherever it is drawn.
- `pg_region_page_shown($page_id, $folder_id, $sent)` (`includes/fn/page_answer.php`) is the one answer: `pg_page_view_access()` of the named page, every access type (a draft: `designer/draft-view-access.md`). Who may not see it gets nothing drawn in that place, no sign-in form, as for a page that is gone.
- Asked in the loop of `get_page_content.php` first, then the header, the edit buttons and the page's own code follow. The page's own region (unnamed, or naming itself) is not asked.
- `pg_cart_region_page_drawn()` (`cart_header_late.php`) asks it too: the cart is prepared early only when the region draws it. A new reader that draws or prepares a named page asks the same function.
- The folder's access type decides, also for an archived folder. The Recycle Bin and Drafts are private.

## What about e-mails?
- `$sent` is true for an e-mail drawn to be sent: the site chose its page and the reader is the recipient, not whoever makes the request.
- The sender says so itself: it gives `get_page_content()` the dynamic property `email_sent`. Nothing of the request sets it, and a drawing without it asks, whatever its mode. A new sender adds it to its call (`tests/page_answer_test.php` reads every call).
- Architect (2026-12-26): the body of a campaign somebody makes from a page asks its maker, so what goes out is what they saw. `pg_email_campaign_page_body()` gives no `email_sent`: it runs in the request of whoever creates the campaign or presses "Take the design again". The stored body is what is tested and sent, whoever sends it.
- An automatic campaign (a profile's page) and a flow's e-mail are drawn for their recipient, as form, order and account mails are.

## What about kept copies?
- The page cache keeps only an anonymous visitor's page (`page-cache-gate.md`), and the search index is drawn signed out, so both hold what a signed-out visitor is shown. A folder changed in the panel makes the kept pages old (`page-cache-invalidation.md`).

## What does the Site Health tile "Regions of Closed Pages" say?
- Short label "Closed pages". It lists the closed pages that regions on public pages name, each with the first three pages it stands on and how many more, linked to the named page's edit screen. Grey, not scored, no button; no tile while there is none (`pg_region_right_status()`).
- Looked for in: a design's code (its pages through the folder's design too, the mobile design while Mobile is on), a page's own code, designer regions, one inside another, and shared components. A common region and a page region are filled after the loop, so a tag in them is never drawn.
- Cost: nothing is searched while no page of a type a region draws is closed. On 6,000 pages with 185 MB of layouts: 0.6 s with none found, 1.4 to 1.6 s with some (2026-12-26); System Status keeps the answer for ten minutes.
- A page's code is searched as bytes (`CAST(… AS BINARY)`): a search by the column's collation took three times as long.

Tests: `tests/region_right_status_test.php`, `tests/page_answer_test.php`. Related: docs/memory/platform/page-number-in-request.md, docs/memory/platform/folder-private-access-walk.md
