---
name: bug-hunt-areas-general-settings-fold
description: Bug hunt of Site Settings › General's folded rows (2026-12-09): what was read, the Software row's silent failing licence check and the Other host names row's false "Redirected", fixed; what read clean
module: general_settings_fold
---

## What was read?
- `includes/fn/general_settings_fold.php`, `includes/settings/general.php`, `includes/settings/fold.php`, the variables `includes/settings/prep.php` gives them, `settings_pane.php`'s save answer, `pg_main_host_redirect_url()` (`fn/seo.php`), `pg_license_site_warning()` (`fn/output.php`), the config row of both install backups.

## What was fixed?
- Software row: a saved key with a Hostname the licence check refuses read "Licence set" in a closed row, while the card inside warned in red that every check fails. Now "· the Hostname fails the licence check", pill "Check fails" (amber), attention, so the pane opens on it. A name only this network knows: "· the Hostname is known only on this network", pill "Local hostname", no attention (the check still runs and spends a site right).
- Other host names value row: with the redirect on and no Hostname saved (or one `pg_main_host_redirect_url()` refuses), it said "Redirected to the site address." though page requests were redirected nowhere. It now asks that function the same question a page request does and says "Switched on, but no usable Hostname is saved: nothing is redirected." in amber.
- Tests: `tests/settings_general_fold_test.php` (`..._software_licence_site`, `..._site_values_redirect_without_hostname`).

## What read clean, and what was left?
- Order, names, icons: as `ui/settings-general.md`. No part is gated: every manager who opens General sees all four rows; only the Set-up fields are an administrator's, inside Organization.
- Organization line (name, city or "Not filled"), Site address line, Date and time line (the request's zone is the site's, `init.php`; a format never saved reads day/month, as the card's radio does). Every line is in `lang()` with its Turkish.
- Left: Verbose database errors on stays in the Software line without a pill or attention: the card's own warning line is the rule, and a developer turns it on on purpose.

Related: docs/memory/ui/settings-general.md, docs/memory/workflow/bug-hunt.md
