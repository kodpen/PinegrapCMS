---
name: new-site-shipping-mail-flow
description: A new installation's "Order Shipped" e-mail becomes an automation flow at the general job's first tick: who marks the conversion due, what the mark covers, what data/ not writable does
module: campaign_profile_switch, install_first_day, order_ship_mark
---

## When does a new shop's shipping e-mail become a flow?
- The installer writes or enables the profile ([[new-site-shipping-mail]]) and marks the conversion due for it; the general job's first tick turns it into a flow with the converter an upgraded site uses ([[core/campaign-profile-switch-writer]]). One way in for new and upgraded sites (architect, 2026-12-25).
- Before, the installation's update steps had marked already, or found no profile to mark, when the installer wrote the profile: it stood above the mark's highest id and stayed a profile for good.
- The flow starts in the state the profile was in, on or off, and the window on events holds as on an upgrade: an order shipped before the tick is mailed by the profile, one shipped after it by the flow.
