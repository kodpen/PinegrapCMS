---
name: new-site-shipping-mail-beta-step
description: A shop installed from a 2026.11.0 beta: the update step that turns its untouched "Order Shipped" profile into a flow, and how a person's profile is told apart
module: campaign_profile_switch
---

## What happens to the "Order Shipped" profile of a shop installed from a beta?
- The update step `upgrade_2026_11_0_beta_shipping_mail_flow()` calls `pg_profile_flow_switch_mark_beta_site()`: the installer's mark, written late. The general job then turns the profile into a flow; the report and the bell line show there, as its people have seen the profile.
- Architect (2026-12-25): only the profile the installer made, and only while no person has made or changed one since; what a person touched stays as it is.
- How they are told apart (`pg_profile_flow_switch_beta_site()`): the installer's row is the last one the installation writes, so a higher id is a person's. It has the installer's name, subject and settings in an offered language (`pg_profile_flow_installer_made()`; not the body, whose lines grew between betas). It is written in one statement, so its two times are equal; every save, import and API call moves `last_modified_timestamp`.
- Any profile made later than an hour after `new_installation`, or changed after it was made, stops the step: the mark covers every profile, a touched one too.
- Nothing is marked on a site without that `new_installation` row (upgraded, restored, or a beta older than the row), with the shop switched off (`config.ecommerce`), or with the profile under the mark or already a flow. So a second run marks nothing.
- A beta site with no mark at all is served by step 11.0.206 of the same run, which marks every profile as on an upgraded site.

## Where is the installer's mark, and why was it not found?
- An installation that finishes in one request (a fast server) has no `DB_DATABASE` constant yet and wrote the mark as `md5(database)`; the site read `md5(database@host)` only. The general job never saw it, so a new shop's shipping e-mail stayed a profile, and on a beta shop step 11.0.206 marked every profile anew, a touched one too.
- `pg_profile_flow_switch_file()` reads the newer of the two files (`pg_profile_flow_switch_newer()`, #20517).

A new shop: `new-site-shipping-mail-flow.md`. The converter: `core/campaign-profile-switch-writer.md`. Tests: `tests/campaign_profile_switch_test.php`.
