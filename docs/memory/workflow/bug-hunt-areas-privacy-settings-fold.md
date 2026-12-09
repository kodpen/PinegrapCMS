---
name: bug-hunt-areas-privacy-settings-fold
description: Bug hunt of Site Settings › Visitors and privacy's folded rows (2026-12-09): three wrong lines of state fixed (IP period, deleted KVKK page, undated statement), what was read clean
module: privacy_settings_fold
---

## What was read?
- `includes/fn/privacy_settings_fold.php`, `includes/settings/privacy.php`, `includes/settings/fold.php`, the facts from `includes/settings/prep.php`, `tests/settings_privacy_fold_test.php`; each line against what the site does (`legal_documents.php`, `visitor_ip.php`, `lead_journey*.php`, `widgets_accessibility.php`).

## What was fixed?
- How long we keep data: records kept 30 days with "Remove IP addresses after" 90 read "IP addresses removed after 90 days", though the record and its address go at 30. An IP period at or past a records period now reads "IP addresses kept with the record" (`pg_privacy_fold_retention()`).
- KVKK notice: a notice page deleted after it was chosen still read "Notice page chosen" with the pill "In use", while the checkout and sign-up link nothing (`pg_legal_kvkk_settings()` drops a missing page). The row now asks `get_page_name()`.
- Accessibility statement: a statement with its texts filled and Statement Date empty read "Not filled", though it is printed with the day it is shown. It now reads "Filled · dated the day it is shown" (`pg_privacy_fold_a11y($date, $filled)`).

## What was read clean?
- Rows' order and names, the registry's sections and keywords, old anchors; the On/Off pills of Visitor tracking, Cookie consent, Legal documents; the KVKK switch never saved (follows Legal documents, `commerce/kvkk-notice-switch.md`); Interest score's On only with tracking and the cookie notice (the journey keeps nothing while the notice is off, `pg_lead_consent_state()`); the retention line before its columns; every line's Turkish (`check_lang.php`).
- Rights: the pane and every Change link of the retention overview (Security, Firewall, API, Privacy centre) open for a manager (role 0-2) alike, so no row leads a reader to a refused screen.

## What was left, and why?
- Cookie consent off reads "Every cookie is set without asking", though the journey's marketing cookie is then never set: the line names the notice's own effect and was built so (#10964); not a fault a user is misled by.

Related: docs/memory/ui/settings-privacy.md, docs/memory/workflow/bug-hunt.md
