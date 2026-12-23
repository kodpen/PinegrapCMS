---
name: account-referral-open-blocks
description: My Account's referral section opened into elements: the values and conditions it stands on, the list account.referrals, the kept link box with Copy
module: widgets_account, widgets_referral, widgets_lists_order
---

## What was opened?
- My Account's section `referral` (#18164), on the model of [[account-tickets-requests-open-blocks]]: "Convert to design elements" on the section's panel puts the reward sentence, the smallest order, the link box, the four share links, the reason lines, the two totals, the referral rows and "No referrals yet." in its place. Before, a designer could select or style none of them.
- Trees: `pg_acct_part()` (`includes/fn/widgets_account.php`) and its twin `_sdAccountPart()`, compared by a test. A saved page keeps its section and the same output; nothing converts by itself. The part is in no starter.

## Where do the values come from?
- `pg_referral_account()` returns, next to the section's HTML, `part`: the values and flags the elements bind to, made by `pg_referral_account_open()`. While the programme is hidden from the member it is empty, so every element drops.
- One element per state: the reward sentence and the share links for a member who can refer, one line for "no completed order", one for an affiliate. The canvas shows them all at once, the site only the one that holds.

## Where do the rows come from?
- The list `account.referrals` ("Referrals of the member"), one row per reward, 50 at most. `pg_sw_list_account_referral_rows()` (`includes/fn/widgets_referral.php`) makes them from the rows the section draws.
- `pg_referral_account_shown()` keeps them for one page view, so one query serves the section and the list. The section's builder must run first; `_pg_my_account_extras()` does.

## Why does the link box stay a section?
- Copy works through an inline script, which an element cannot carry. The box is the section `referral_link` (`pg_referral_account_link_html()`), kept closed inside the opened part: it can be moved, wrapped or removed, not taken apart. It prints nothing while the member cannot refer.

## Why does the smallest order sentence begin with a space?
- It is an element of its own, with its own condition, after the reward sentence in one paragraph. The space belongs to it, so none is left when no smallest order is set.

## How was it checked?
- `tests/account_closed_blocks_test.php`: the opened part against the section, the twins, and the section's HTML against a copy of the code before the change.
- On a sandbox: the section converted, the tag of a friend's initials changed, published and read as the member; both forms read as four members (can refer, no referral yet, no completed order, affiliate) with the same words.
