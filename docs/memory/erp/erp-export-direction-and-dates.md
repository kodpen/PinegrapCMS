---
name: erp-export-direction-and-dates
description: ERP Export screen — which formats take a direction, how its typed dates are read, who gets the receipts file, the record limit warning
---

## Which formats take the Direction selector?

A profile in `erp_export_profiles()` lists its `directions`; the first is
the default. Only `csv_invoices` lists both (`sales`, `purchase`);
`parasut_invoices` lists only `sales`, because its template is Paraşüt's
sales invoice import. Profiles without the key (accounts, receipts) have no
direction. The screen disables the selector unless the chosen option's
`data-directions` holds two values (a disabled select posts nothing).

## What does the server do with a posted direction?

`erp_export_filters($input, $profile)` takes it through
`erp_export_direction()`: the posted value when the profile lists it, else
the profile's first. `erp_export_direction_refused()` makes the screen show
"This format writes sales invoices only." when a purchase is posted for the
Paraşüt sales format. Before this, a purchase run filled the sales template
with suppliers as customers and marked the purchases exported (#5731).

## How are the Start and End dates read?

With `pg_date_input_iso()`, so the dotted Turkish `01.10.2026` is taken like
`01/10/2026` and ISO; `validate_date()` knew no dot and refused it (#5732).

## Who sees the reconciliation letter's send form?

Not a read-only accountant (`USER_ERP_READONLY`): `erp_reconciliation.php`
leaves the "Send by e-mail" card out for them, as `validate_erp_access()`
refuses their POST. The preview and the PDF stay (#5587).

## Who may export receipts?

Only a user with the cash right (`erp_can_open_receipt()`, role below 3 or
`manage_erp_cash`), as on the till and receipt screens:
`erp_export_profile_allowed()` leaves the receipts profile out of the
Format list, refuses a posted one ("Choose a format.") and `?entity=receipts`
preselects invoices. Before, the ERP right alone wrote the whole cash book.

## What when a run reaches the record limit?

`ERP_EXPORT_MAX_ROWS` (20,000 records) cuts every fetch. A run that reaches
it gets the warning of `erp_export_limit_warning()`: record the run and
export again with "Only records not yet exported in this format", or a
shorter range. Before, the file was cut without a word.

## Which column of the invoices CSV holds a second tax?

Its own ones alone (`erp_export_rows_csv_invoices()`): VAT is the first tax,
so net, VAT and the second tax add up to the total. Before PR #22896 VAT held
both and the second was written twice. With the second tax's name cleared in
the settings there are no such columns and VAT holds the whole tax.
