---
name: address-warnings-by-country
description: The words a server warning uses for an address's city, state and postcode box: those of pg_address_labels() for the country sent with the form, at every door that takes an address
module: shipping
---

## Which word does a warning use for the city and the state box?
- The label's word: `pg_address_labels()` for the country that was sent with the form (`address-labels-by-country.md`). Turkey: "İlçe gerekli." and "İl gerekli."; any other country, or none sent: "Şehir gerekli." and "Eyalet / İl gerekli." The United Kingdom: "Postcode is required.", elsewhere "Zip Code" (#23193).
- Left empty: `pg_address_required_error($slot, $country)` (`includes/fn/shipping.php`) gives the whole sentence, in the page's language. A door never writes a sentence of its own.
- Too long: `pg_address_liveform_lengths()` (`includes/fn/address_lengths.php`) reads the country control beside the box (`billing_country`, `business_country`, `shipping_<id>_country`) and hands it to `pg_address_text_field($name, $country)`.
- Symptom it fixed (#21904, issue #21903): a box labelled İlçe was called "Şehir" by the server, one labelled İl "Eyalet/İl".

## Which doors ask it?
- Express order (recipient in `express_order.php`, billing in `submit_order.php`), `billing_information.php`, `shipping_address_and_arrival.php`, `affiliate_sign_up_form.php`, the address book of My Account and of the storefront API (`pg_address_book_check()`), the storefront cart's address, the storefront checkout's `missing` list (`pg_order_billing_missing()`, by the billing country), "Send again" on an order.
- My Account's profile asks for neither box; it only gets the too long warning.
- Verified shipping addresses (screen and API) hold a state and no country: `pg_verified_shipping_address_form_label_country()` answers 'TR' for a Turkish state.
- The API's field names (`city`, `state`, `state_id`) and codes stay; only the message changes.

## Which places keep "City" and "State"?
- The list of verified shipping addresses edited in place: its message names the column's heading, over rows of any country.
- The USPS address check in `shipping.php` (US addresses only).

## How do the labels of the "Send again" dialog follow the country?
- Every delivery's country box has the same name, so `pg_ship_to_district_script()` cannot find the right one; the dialog's own script swaps the labels inside the fieldset.
- It changes the label's first text node, not `textContent`: the panel appends the "*" of a required box to the label, and `textContent` removes it.

Related: docs/memory/commerce/address-labels-by-country.md, docs/memory/commerce/address-text-lengths.md
