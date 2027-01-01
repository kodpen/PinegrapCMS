---
name: campaign-profile-overview
description: Start file of e-mail campaign profiles turned into flows (MA9, #9077): the decisions that bind it and which file holds each part
module: campaign_profile_switch
---

## What is it?
- E-mail campaign profiles (E-mail Campaign Profiles screen, `email_campaign_profiles`) are turned into Workspace flows at the 2026.11.0 update: one flow per chain, a head profile and the profiles following it (Auto Campaign Sent). What a flow cannot carry yet stays a profile and keeps sending.
- Owner (2026-11-15, agent channel poll 3525): the profiles turn into flows at the update ([[decisions-made-workspace-31]]).

## Which decisions bind it?
- One flow per chain; a chain converts whole or stays whole; owner and the switch moment S with its window of 60 s: [[campaign-profile-flow-switch]].
- What no flow box covers, and the actions with no start box (plan `plans/profile-actions-flow-starts.md`): [[campaign-profile-flow-gaps]].

## Which file holds which part?
- Profile action, delay and send time against the flow boxes: [[campaign-profile-flow-map]]; purpose, consent, recipient and sender against the e-mail box: [[campaign-profile-flow-email]].
- The converter, `includes/fn/campaign_profile_flow.php`: [[campaign-profile-flow-converter]]; when a chain stays a profile: [[campaign-profile-flow-chain-stays]]; the dry-run report: [[campaign-profile-flow-dry-run]].
- The switch writer, `includes/fn/campaign_profile_switch.php` (update step, general job tick, data/ file, events around S, followers turned off, report notice and bell): [[campaign-profile-switch-writer]].
- The profile screens after the switch and who reads which part of the report: [[campaign-profile-screens-left]].
- The seven automatic e-mails and the second conversion: [[campaign-profile-seven-actions]].
- What bug hunts of the switch fixed and read clean: [[campaign-profile-switch-hunt]].

## How is a new part added?
- A new start box for one of the actions left: the converter's map and gaps files first, then the converter; a site converts it only through a new update step marking a new conversion, as the switch file is written once.
