---
name: design-template-salon-words
description: Beauty Salon template wording (1.1.1, #4807): hizmet and randevu, own keys for the booking field, staff shortcut and statuses, e-posta page names; sample days and times fit the opening hours (#4944).
---

## Which Turkish words does it use? (1.1.1, #4807)
- "Hizmet" and "randevu" throughout: the booking field is `Treatment` ("Hizmet"; shared `Service` is "Servis"), the staff shortcut `Every appointment, newest first, with its status.`, the statuses Requested, Confirmed, `Appointment completed` ("Tamamlandı"), `Appointment cancelled` ("İptal edildi"); shared `Completed`/`Cancelled` stay the panel's. E-mail page names start "e-posta-". Installed sites keep stored labels and status values. Test: `test_salon_turkish_words`.
- The other templates name what the business offers with `Service (booked)` / `Services (booked)` ("Hizmet", "Hizmetler"; `if_known`, else the plain word, `core/panel-shared-keys.md`), never the shared `Service` / `Services`. Only the workshops keep "Servis": the dealership and the bike shop. Installed sites keep their words. Test: `tests/design_template_service_words_test.php`.

## Do the sample days and times agree with the opening hours? (#4944)
- Yes. Hours: Monday closed, Tuesday–Friday 10:00–20:00, Saturday 09:00–19:00, Sunday 11:00–17:00 (`$hours` in `parts.php`). No stylist works on a Monday (Deniz Tuesday to Saturday, Leyla Thursday to Sunday); the booking times start at 10:00 and the evening one says `Tuesday–Friday`. Test: `test_salon_sample_days_and_times_fit_the_hours`. Before #4944 two stylists worked Mondays and the form offered 09:00 and evenings on every day (#4805).

## What does the online booking sell?
- The sample services of `pinegrap-salon.php` (`booking`) are treatments of the price list in `parts.php`: Cut & Blow-dry 60 minutes, Colour & Gloss 120, Gel Manicure 60, each at its "from" price (1.5.1). Before, it sold "Haircut" 45 minutes for $35 and "Manicure" 45 minutes for $25 beside a list saying 60 minutes from $45 and 60 minutes for $35. Change both together. Test: `test_salon_online_booking_sells_the_price_list`.
- The booking's price is in the site's base currency (`$online_prices` in `parts.php`: USD, TRY; 1.5.2): a lira site sold the cut at ₺45 beside a list saying ₺1.400. Test: `test_salon_online_booking_costs_the_lira_price_list`.
