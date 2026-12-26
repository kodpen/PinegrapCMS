---
name: new-site-shipping-mail-flow
description: A new installation's "Order Shipped" e-mail becomes an automation flow at the general job's first tick: who marks the conversion due, what the mark covers
module: campaign_profile_switch, install_first_day, order_ship_mark
---

## When does a new shop's shipping e-mail become a flow?
- The installer writes or enables the profile (`new-site-shipping-mail.md`) and marks the conversion due for it; the general job's first tick turns it into a flow with the converter an upgraded site uses (`core/campaign-profile-switch-writer.md`). One way in for new and upgraded sites (architect, 2026-12-25).
- Before (#20324), the installation's update steps had marked already, or found no profile to mark, when the installer wrote the profile: it stood above the mark's highest id and stayed a profile for good.
- The flow starts in the state the profile was in, on or off, and the window on events holds as on an upgrade: an order shipped before the tick is mailed by the profile, one shipped after it by the flow, each once.

## Who marks, and what does the mark cover?
- `pg_install_order_shipped_mail()` ends with `pg_profile_flow_switch_mark_new_site()`, so a site without a template, one with a template, the classic sample site and the command line all mark.
- The ceiling is the highest profile id, so the starter's other rows go the way they go on an upgraded site. The English starter's "Order Assistance" (`order_abandoned`, off) has no start box and stays a profile.
- It writes over the update steps' mark. What is switched is read from the flows, so nothing is turned twice.
- A tick already running keeps a mark made meanwhile (`pg_profile_flow_switch_keep()`).
- A design template request sent again answers `keep` once the profile is a flow; it would otherwise have enabled the profile beside its flow and mailed twice.

## Where is the installer's mark?
- In `config_text`, as an upgraded site's (`core/campaign-profile-switch-mark.md`). Earlier betas wrote a file, named `md5(database)` by an installation that finished in one request and `md5(database@host)` otherwise; `pg_profile_flow_switch_file()` finds the newer of the two (#20536).

## Does the owner see a report?
- No. The state holds `new_site`: no "Profiles turned into flows on …" on Automatic sends and no bell line, as the owner never had those profiles. The Site Log keeps its lines.

## What does the shipment card say afterwards?
- Nothing while the flow is live; "No shipping e-mail is set up" and "Set it up" once it is paused or deleted, as nobody is mailed then (`order-mark-shipped.md`). The Workspace's booking move line reads flows the same way (`pg_event_flow_mails('booking.rescheduled')`).

## What about a shop installed from a 2026.11.0 beta?
- `pg_profile_flow_switch_mark_beta_site()` marks it once: every profile was made within an hour of the installation (`new_installation`) and one stands above the ceiling, not yet a flow. No update step calls it yet. The report and the bell line show there.

## What to know when trying it?
- A site installed without a template starts in maintenance mode: campaigns wait for its end (`platform/maintenance-mode-jobs-wait.md`), so the e-mail of an order shipped before the tick leaves only then.

Tests: `tests/campaign_profile_switch_test.php`, `tests/install_first_day_test.php`, `tests/order_ship_mark_test.php`.
