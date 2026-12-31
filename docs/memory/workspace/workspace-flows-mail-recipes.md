---
name: workspace-flows-mail-recipes
description: Quick setup recipes for the automatic e-mails (left cart, review due, subscription changes, shipped…), and where a "no e-mail is set up" warning leads once no profile is left
module: mail_setup_door
---

## Which recipe sets up which automatic e-mail? (#23878)
- One for each start of [[workspace-flows-mail-starts]], and one for a shipped order, in the quick setup and on Communication › Automatic sends ([[ui/messages-area-automatic-tab]]):

| Recipe key | Start | Wait | Purpose |
|---|---|---|---|
| `cart_left` | `order.abandoned` | 1 day | marketing |
| `review_due` | `order.review_due` | 7 days | marketing |
| `product_ordered` | `order.product_ordered` | 1 day | marketing |
| `credit_ending_mail` | `credit.expiring` | none | info |
| `access_ending` | `access.ending`, 7 days before | none | info |
| `subscription_price` | `subscription.price_changed` | none | info |
| `subscription_changed` | `subscription.updated` | none | info |
| `order_shipped_mail` | `order.shipped` | none | info |

- Purpose and wait follow what a new campaign profile started with ([[core/campaign-profile-start-by-action]]). The review waits 7 days, not 1: its start comes with the shipment, when the parcel is still on its way.
- `product_ordered` asks for a word of the product's name first: without it an order of ten products would write ten e-mails.
- The two subscription recipes hold no Wait and no Condition: only a flow that mails at every run counts as telling the customer ([[workspace-flows-subscription-change]]).

## What may their texts hold?
- `^^fields^^` the start fills: its values, its family's fields ([[workspace-flows-email-record-fields]]) and the contact's `name`. Never a link field in a subject or a `{{…}}` value.
- A field that may be empty stands in a block: `$make->greeting()` for the first line, `$make->when_filled()` for a line that goes with its field.

## Where does the left cart's link come from?
- The box fills only the code. The page's address is written into the text when the recipe is offered: `ws_flow_quick_cart_page()`, the cart page, else the express order page, that any customer can open. A shop without one gets a text without a link.
- A cart page renamed later leaves the old address in flows already made.

## Where does "no e-mail is set up" lead?
- `pg_mail_setup_door()` (includes/fn/mail_setup_door.php): My Campaign Profiles while a profile no flow was made of is left, switched off or not; with none, `workspace_flows.php?quick=<recipe>`. Before, the profiles' address went on to the Automatic sends tab, and the reader had to find the recipe.
- Asked by: "Mark as shipped" on an order, the question of "Mark Shipped Selected" on All Orders, the price warning on Subscriptions, on a product and after a price change. With no profile left the price warning names none.
- Whoever may not open the Flows screen keeps the profiles' address.
- Settings › Bookings › Messages keeps its "Change": the booking reminder is still a profile.

Tests: `tests/workspace_flow_recipes_mail_test.php`.
