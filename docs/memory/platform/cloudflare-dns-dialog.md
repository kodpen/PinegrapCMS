---
name: cloudflare-dns-dialog
description: Cloudflare Tools DNS records (#3628): hidden dialog groups disabled, MX priority into Edit, Content required where shown, Edit keeps comment/tags/settings, every page of records listed
module: cloudflare_tools
---

## Why are hidden fields disabled in the DNS dialogs?
- The MX box (`add_priority` / `edit_priority`) and the SRV box (`add_priority2` / `edit_priority2`) are both named `priority`. A field hidden with `d-none` is still posted and PHP keeps the last one, the empty SRV box, so an MX record reached Cloudflare with priority 0.
- `toggleExtraFields()` in `cloudflare.php` now shows/hides each `.type-extra`, `.common-content` and `.proxied-only` group and sets `disabled` on its fields to match. Keep both ids: `tests/cloudflare_names_test.php` pins them.

## Why did Edit reset an MX priority?
- The row's Edit button only carried SRV and CAA `data` keys. Cloudflare returns an MX priority at the top level of the record, so the MX row now gets `data-priority` from `$r['priority']` (SRV falls back to it when `data.priority` is missing), and the Edit show handler fills `edit_priority` before the toggle runs.

## Why did Edit turn a TTL of 1800 into Auto?
- The TTL list offers 1, 60, 300, 3600 and 86400. A record with another TTL (1800, 120 set outside the panel) left no option selected, the form posted no `ttl` and the payload fell back to 1 (Auto).
- The Edit show handler now adds an option for a TTL the list lacks (labelled in seconds, as the table prints it) and selects it; a record save (`add_record`, `edit_record`) that posts no `ttl` is refused with "TTL is required." instead of saving Auto.

## When is Content required?
- Whenever it is shown: A, AAAA, CNAME, TXT, MX and NS. SRV and CAA hide it, and the toggle clears `required` with it, so the browser stops a blank value instead of Cloudflare refusing it in English after the redirect.
- Number boxes carry `min`/`max`: 0–65535 for priority, weight and port, 0–255 for CAA flags.

## How does the record table print names and contents?
- `h(truncate(…, 50))`: a TXT record's text, or a record made outside the panel, may hold markup. Before #5144 the Name and Content cells printed it raw.

## Why does Edit Record read the record first?
- Cloudflare's PUT overwrites the whole record and the dialog posts only type, name, TTL, content, proxied and the type's own fields, so a save cleared the comment and tags set in the Cloudflare dashboard. `edit_record` now GETs the record and `pg_cloudflare_record_kept_fields()` sends back its `comment`, `tags` and, while the type is unchanged, its `settings` (a CNAME's `flatten_cname` is refused on an A record). A failed read stops the save with its reason.

## Are all records listed?
- Yes: the read follows `result_info.total_pages` (`pg_cloudflare_dns_next_page()`, 100 a page, at most 50 pages). Before, only the first 100 records were listed and the rest could not be edited or deleted here. A later page that fails keeps the records read so far and adds "DNS records request failed: …".
- Add Record, Edit Record and Delete post a custom analytics period's dates (`$period_fields`), as the switches do, so the redirect keeps them.

Pinned by `tests/cloudflare_dns_dialog_test.php` and `tests/cloudflare_dns_records_test.php`.

Related: docs/memory/ui/panel-accessible-names.md
