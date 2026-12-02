---
name: bug-hunt-areas-short-links
description: The bug hunt of short links (2026-12-02, #12919): the four faults fixed, what was read and opened on a sandbox and found clean, what was left open
---

## Which area was hunted?
- Short links: the Short Links list (`view_short_links.php`, its quick edit), the create and edit screens (`add_short_link.php`, `edit_short_link.php`, `includes/forms/short_link_form.php`), the File Manager wizard's checks (`pg_short_link_read_request()`), names, destinations, the redirect (`router.php`, `pg_short_link_location()`, patterns at 404), use counts, CSV export and import, the Recycle Bin rules.
- Screens opened on a sandbox at 1440 and 390 px, light and dark: the list, Create (also in One-time mode), Edit of a page, product group, long-named URL, pattern, timed and expired link.

## What did the hunt's PR fix?
- A link changed from a page to a URL or a file kept its tracking code: the hidden field still posted it. It was shown in the list's Tracking Code column and used nowhere. The classic screens, the quick edit and the wizard now keep a code only for a page, product group or product (`pg_short_link_tracking_code_kept()`).
- The wizard refused a file link without its file with "Destination URL is required."; it says "File is required."
- The edit screen of a timed link said nowhere until when it opens or that it had expired (only the list did): the Summary has a "How it opens" line.
- Create in One-time mode showed the typed name as the link's address in the Summary; the address is generated, so the row is hidden.
- Tests: `tests/short_link_tracking_code_test.php`, `tests/short_link_form_test.php`.

## What was read clean?
- Binned destinations on the list, CSV and redirect; the name-held-by-a-binned-link message; the edit screen's 409 for a binned link; restore and duplicate naming; patterns honour the bin and expiry; the one-time gate spends a link once; the CSV export's formula guard and the import's checks.

## What was left open?
- The External API still stores a tracking code on a URL or file link (`includes/api/resources/short_links.php`): not changed, its answer is part of the API contract.
- The CSV export lists an expired timed link like any other; imported elsewhere it becomes a permanent redirect.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-redirects-urls.md, docs/memory/ui/short-link-shared-form.md
