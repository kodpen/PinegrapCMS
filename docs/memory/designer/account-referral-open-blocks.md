---
name: account-referral-open-blocks
description: My Account's referral section opened into elements: the values and conditions it stands on, the list account.referrals, the kept link box with Copy
module: widgets_account, widgets_referral, widgets_lists_order
---

## What was opened?
- My Account's section `referral`, on the model of [[account-tickets-requests-open-blocks]]: "Convert to design elements" on the section's panel puts the reward sentence, the smallest order, the link box, the four share links, the reason lines, the two totals, the referral rows and "No referrals yet." in its place. Before, a designer could select or style none of them.
- Trees: `pg_acct_part()` (`includes/fn/widgets_account.php`) and its twin `_sdAccountPart()`, compared by a test. A saved page keeps its section and the same output; nothing converts by itself.
