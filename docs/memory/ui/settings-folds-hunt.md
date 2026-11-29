---
name: settings-folds-hunt
description: Bug hunt of the Site Settings fold modules (includes/fn/*_settings_fold.php, area settings-folds of bug-hunt-areas-10.md): files read, faults fixed, what was read clean
---

## Which hunt read the fold modules?
- Area `settings-folds` of `workflow/bug-hunt-areas-10.md`: the thirteen `includes/fn/*_settings_fold.php` modules and what their panes in `includes/settings/` print from them.
- Read by #12469 (2026-11-29). The other hunts on the same panes that day: Languages (#12459), Maintenance and Accounting (#12454); their panes were left to them.

## What did it fix?
- Contact › "Chat on the site": a chosen operator whose account was deleted kept the row at "On, answered by #5 (deleted)". `pg_chat_site_enabled()` reads only the id, so the bubble still shows, and chat.php refuses a visitor's first message ("Chat is not available right now."). Now `pg_contact_fold_chat_site()` takes `$found` (contact.php checks the user row) and says "The chosen operator's account is deleted: visitors cannot start a chat", amber "No one answers", the row opened.
- SEO › "Social sharing": with "Share card" on where the server draws no card (no Imagick, drawing paused, or failed text check; `pg_share_card_active()` false), the row said "Share card on" while pages shared the default image. Now `pg_seo_fold_social()` takes `$drawn` (`$share_card_drawn` of prep.php): "Share card on, but this server cannot draw it", amber "Not drawn", the row opened.
- Tests: `tests/settings_communication_fold_test.php`, `tests/settings_seo_fold_test.php`.

## What was read clean?
- The fold modules of General, SEO, Firewall, Security, Commerce, Privacy, Communication, Appearance, Integrations, Fediverse, Languages, Maintenance and Accounting, and `includes/settings/fold.php` (the open row is the first with attention).
- Two-step verification's line follows the select's values (99 not required, 0 to 3 by role, as `pg_mfa_required_for_user()` compares); HSTS is named only with Secure Mode, as `waf_send_security_headers()` sends it; the CSP mode only with security headers on.
- Fediverse follower links are actor ids fetched over HTTPS before they are stored; every list row escapes its values.
- The Google Merchant facts count as filled only from 0 up (-1 is a blank field).
