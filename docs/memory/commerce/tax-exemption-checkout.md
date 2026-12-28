---
name: tax-exemption-checkout
description: How the checkout, the counter sale and POST /orders follow a contact's tax exemption certificate, line by line, and the setting "Only for customers with a certificate"
module: tax_exemption, tax_exemption_box
---

## Which lines does a ticked tax-exempt box exempt?
- Signed-in customer with a certificate whose last day is not over: the lines taxed where it holds (`pg_tax_mode_at()`); the other lines are taxed.
- Anybody else, setting off: the whole order, as before. An ended certificate alone does not close the box (owner, poll 475, `workflow/decisions-made-schema-102.md`: open to everybody until the setting is on); it only starts unticked.
- Asked the same way by the tax pass (`update_order_item_taxes()`), the cart's estimate and prices (`pg_cart_tax_lines_today()`) and the untaxed shipping (`pg_order_untaxed_recipients()`), through `pg_checkout_exempt_places()`.
- A guest, and staff seeing the page as a customer, has no certificate, whatever e-mail is typed.

## When is the box ticked, and who takes it off?
- `pg_checkout_exempt_open()` runs before a checkout page takes the tax: it ticks the box (on the order too) when a certificate holds where a line goes, or while no address is known; not again once the customer unticked it (`$_SESSION['ecommerce']['tax_exempt_box']`).
- `pg_checkout_exempt_posted()` takes the post, called by `pg_vat_checkout_apply()`: 0 where the box is not offered.
- `pg_checkout_exempt_settle()` runs on the preview and at the submit: a certificate that ran out since, or that holds nowhere the order goes, takes the box off and says so once.
- A box drawn unticked and left so is no answer (mark `by` `open`): the address may be typed after it was drawn. The settle ticks it when a certificate holds at the address posted, and says so once where the layout has a box. Before PR #22550 it counted as a no, and the certificate's holder was taxed.
- `POST` of the storefront checkout forgets the mark after its post: a call has no visit, so its totals are the next `GET`'s.
- A box a certificate had ticked is never read as one ticked by hand the day after.
- Back from a payment service the certificates are asked for the day the order was sent, so the total stays the paid one. A box ticked by hand stays so there, whatever certificate or setting came since.
- A layout without the box asks nobody: the certificate answers.

## What is the setting?
- Site Settings › Commerce, "Only for customers with a certificate": `config_text` `ecommerce_tax_exempt_needs_certificate` ('1' on). A yes then needs a certificate behind it, at every door (`pg_contact_tax_exempt()`).

## What does the page say?
- `includes/fn/tax_exemption_box.php`: where the certificates hold, which one ran out, and "send your certificate to the shop" where the box is hidden. The lines are placed into the drawn page, so a site's own layout and a designed form need no change.
- An order with exempt and taxed lines says so on the preview, the receipt and the invoice's note (`pg_order_exempt_in_part()`).

## The counter sale and POST /orders?
- The switch is on by itself for a customer whose certificate holds at the shop today; with the setting on, a line stands in its place for everybody else. The Site Log says whether a person or the certificate did it.
- `tax_exempt` true without such a certificate is 422 on that field while the setting is on.

## What about a renewal?
- It follows its own line: one that was taxed in a partly exempt order renews with tax (`pg_tax_exempt_line_order()`). An exempt line renews exempt while the certificate holds (`subscriptions-renewal-certificate.md`).
- A subscription whose profile lives at an older payment service has no row here: nobody can be told, it stays exempt.
- "Allow tax-exempt" switched off ends nothing that runs; its small line says so.

Tests: `tests/tax_exemption_checkout_test.php`, `tests/tax_exemption_test.php`, `tests/counter_sale_tax_exempt_test.php`.

Related: docs/memory/commerce/contact-tax-exemptions-table.md, docs/memory/commerce/counter-sale-tax-exempt.md, docs/memory/commerce/eu-vat-checkout.md, docs/memory/commerce/charges-of-an-untaxed-buyer.md
