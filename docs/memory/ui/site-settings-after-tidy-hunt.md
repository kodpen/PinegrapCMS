---
name: site-settings-after-tidy-hunt
description: Bug hunt of Site Settings (2026-12-28): a pane left open wrote old values back, jobs switched on again, lost currencies, figures cut without a word; what read clean, what was left
module: ecommerce, output, product_feeds, carrier_labels
---

## What does a save of a pane left open write?
- The fields changed on it. Any other goes as the pane would be drawn at that moment, so a setting another tab, another person or the software changed meanwhile stays. Before, every field was written back: a limit set to 44 in one tab went back to 30 when another tab saved a different box.
- `send()` in `backend.src.js` reads the pane again (`settings_pane.php?pane=…&again=1`), then `pgSettingsKeepOthers()` builds the post field by field. A field changed on both sides takes the last save. Without that answer the form goes as it stands.
- The answer to `again=1` hands nothing over: the session is put back as it was, so a notice or a typed form waiting for the next real read is not used up.
- Kept together: the `[]` columns of one record's rows, `<name>_was` with its field, and the fields of an add form (`name[new][…]`) once one is filled in: with the place in the order drawn anew, a service sent again after a lost answer was added twice (#23316). A pane drawn by another release goes as posted, for the save to refuse. A field the pane no longer draws goes as it was.
- The page without JavaScript (`screen.php`) still writes every field.

## Which saves switched a scheduled job on again?
- Accounting (`erp_stock_plan_job`), Product Feeds (`product_feed_job`) and the carrier services (shipment tracking): every save put the job back in `config.job_dispatch`, over its own switch under Updates and maintenance. Now only the save that switches the feature on does.
- İYS does the same on its page of Connections (`pg_iys_settings_save()`); outside this area, left.

## Which values were lost or changed without a word?
- Accounting's allowed currencies: a code without a box (the base, a currency not listed yet) was dropped, so a shop with one currency lost the whole list. `erp_fx_codes_to_store()` keeps it.
- Refused now instead of cut: page revisions 1-500 and 1-3650 days (a 0 became 1), unpaid bank transfer orders 0-255 days, gift card validity 0-65535 days, Surcharge and the store credit bonus past 100 percent (`pg_settings_commerce_figure_refusals()`).
- Refused now instead of stored: a new Trusted Proxies entry that is no address or range, and a Hostname with a space, an @ or a comma (`pg_general_hostname_refusal()`). One stored earlier stops no other save.
- The refusal to move the base currency named "Maintenance › Database Engine"; the screen is under System tools.

## What read clean?
- All twenty panes saved unchanged, then one field at a time, stored rows compared: nothing else moved. Secrets are drawn empty and an empty box keeps them.
- Manager beside administrator: fields a manager does not see keep their values, and posted by a manager they are left out.
- The links to a pane or card in the code; 55 Turkish search words, old names among them; the twenty panes at 390 px in Turkish and German with every row open, no sideways scroll.
- Emoji in names, addresses without https, periods outside their limits on Visitors and privacy.

## What was left?
- Whole-number boxes with `min` and `max` in Accounting and Updates and maintenance are still cut to the limit; the pane shows the stored figure after the save.
- Not tried: searching in German, every pane in dark, the keyboard alone, a site updated with old values, what each hourly cleanup deletes.

Tests: `settings_left_open_test.php`, `settings_job_stays_off_test.php`, `settings_currencies_without_box_test.php`, `settings_figures_told_test.php`.
