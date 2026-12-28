---
name: account-existence-setting
description: The setting that never says whether an e-mail address has an account, start here: why, the owner's decision, what every door keeps while it is on, which file holds what, AE1 to AE4 with PRs
---

## What is it for?
- Where being a member is itself private (a clinic, an association), a site answers an address with an account and one without alike.
- Owner (2026-12-25, agent channel poll 520): "Site ayarı olsun, kapalı başlasın". One setting, off on every site, a running site unchanged (`workflow/decisions-made-schema-117.md`). Poll 527: the table a waiting request lies in (`workflow/decisions-made-schema-119.md`).

## Which file holds what?
- `account-existence-doors.md`: the row, the one function, when the switch is drawn, every door by its step, what is no door (AE1, #20679; the last doors and the switch AE4, #21600).
- `sign-up-by-link.md`: sign-up, membership sign-up and the storefront API's sign-up through a link (AE2, #20801).
- `account-opening-one-answer.md`: the account a form and the checkout open (AE3, #21444). `form-record-says-no-account.md`: what a form's record tells.
- `account-address-by-link.md`: a member's change of address.

## What does every door keep while it is on?
- The same sentence, the same next page and about the same wait for a known and an unknown address; each door's test compares both.
- A new address gets a link and its request waits 24 hours at most; opening the link changes nothing, and no password is kept before the link's page is sent. A known address gets an e-mail that somebody tried, with the sign-in and "Forgot password" links.
- E-mails to a known address: one an hour an address. The sign-up limit counts every try.
- The switch is neither drawn nor saved until every door follows it: one list in code names each door, and a new door is added there.

## What is not in it?
- A site with the switch off: nothing changes.
- A taken username is still said to be taken; a username that is an e-mail address is refused for everybody.
- The membership confirmation link answers "invalid" when its address got an account meanwhile.
- Staff screens, the API with a key and the Workspace are not doors.

Related: docs/memory/core/account-existence-doors.md, docs/memory/core/form-account-shared-device.md, docs/memory/ui/settings-accounts.md
