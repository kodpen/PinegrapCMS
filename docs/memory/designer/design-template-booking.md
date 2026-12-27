---
name: design-template-booking
description: A template's `booking` key (TF2): sample services and weekly hours, Publish making them when Settings › Bookings has no service, the publisher as staff, the journey's "Booking hours" step
module: design_template_booking
---

## What does a template's `booking` key hold?
- `'booking' => array('services' => array(array('name' => lang('Haircut'), 'minutes' => 45, 'price' => 3500), …), 'staff' => array('hours' => array(2 => array(array('09:00', '19:00')), …)))` in `includes/design_templates/<id>.php`.
- `price` is an integer in minor units of the site currency (3500 = 35.00), 0 for free. `minutes` 5 to 1440. `hours` as Settings › Bookings keeps them: ISO weekday 1 to 7, ranges in order, none touching (`pg_booking_hours_clean()` must give them back unchanged).
- The 27 templates that place the booking widget carry it: salon, clinic, law, architecture (TR21), bikeshop (its fit packages), brewery, cafe (TR2, #13403), cityhall (TR26), construction (TR27), coworking, dealership (TR17, #13468), drivingschool, florist, gallery and skiresort (TF12), gym, homeservices (TR31), library (one group study room), museum, pharmacy, photo, realestate (TR5, #13413), restaurant, school, sportsclub (TR44, #13502), veterinary, wedding.
- Each one's hours are near the opening hours its pages show.
- Rooms: `'resources' => array('desk' => array('name' => …, 'count' => 40))`, and a service's `'needs' => array(array('desk'))`. A service with `'hours'` is one nobody takes; `staff` is there only when some service has none. A room's name in use on the site is numbered on (`pg_booking_resources_add()`). Coworking is the example.

## Who is the staff member?
- The person who publishes. A Bookings staff member is a panel user (`booking_staff.user_id`, no name column), so a sample person would need a new sign-in; none is made. They get every sample service that needs a staff member and the template's hours. Already staff: their hours stay when they have some, the services are added; the Publish sheet's "Staff: you" line counts the days of the hours they keep.

## When does Publish make them?
- One set-up of `pg_design_template_publish_setups()` ('booking', after 'features'), so the Publish sheet of a never-saved template design lists each service with its minutes and "Staff: you" with its days, under the note "Sample services for the booking page: …".
- Only while `booking_services` is empty and the booking tables exist (`pg_design_template_booking_due()`); a site that set its bookings up keeps them. One Site Log line names the services.
- A site installed with a template gets them too (`includes/install_design_template.php` runs the set-ups).

## How does the set-up journey know?
- Every set-up run calls `pg_launch_journey_template_noted()`: it reads the template (`pg_design_template_places_booking()`, a widget with `regionType` booking) and stores `booking: true` in the `launch_journey` row; it is never taken back.
- The facts carry it as `booking_template`; `pg_launch_journey_steps()` then puts "Booking hours" after domain_ssl whatever the purpose, and the booking facts are read. A clinic has the step as before. `pg_launch_journey_template_purpose()` only suggests a purpose.

## Which test covers it?
- `tests/design_template_booking_test.php`: every shipped template's key has the shape, a template has the key exactly when it places the widget, refused shapes (a price as text or float, an unknown key, overlapping hours), the reader and the items. `tests/launch_journey_test.php` covers the step and the stored flag.

## What is left?
- Save on a draft tab or Ctrl+S on a never-saved template design runs no set-up: `includes/designer_screen.php` was held by another PR (`design-template-features.md`).

Related: docs/memory/designer/design-template-booking-mail.md, docs/memory/designer/design-template-features.md, docs/memory/designer/booking-templates.md, docs/memory/commerce/bookings-model.md, docs/memory/ui/launch-journey-catalogue.md
