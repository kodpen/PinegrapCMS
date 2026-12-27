-- What the walk of the site's pages (tools/site_smoke.php) needs and the
-- starter site has not: a customer who signs in and an event to open and to
-- reserve. Run on the install check's own database only. {password} is the
-- hash of the walk's password.

INSERT INTO contacts (first_name, last_name, email_address) VALUES ('Site', 'Smoke', 'customer@example.test');

INSERT INTO user (user_username, user_email, user_password, user_password_algo, user_role, user_home, user_contact, user_timestamp)
VALUES ('site-smoke', 'customer@example.test', '{password}', 2, 3, 0, LAST_INSERT_ID(), UNIX_TIMESTAMP());

-- The date is reserved with the first product that is ticked rather than
-- counted, asks no form and is not shipped.
INSERT INTO calendar_events (name, published, short_description, full_description, start_time, end_time, notes, no_remaining_spots_message,
	reservations, limit_reservations, number_of_initial_spots, reserve_button_label, product_id, next_page_id, show_start_time, show_end_time)
SELECT 'Site smoke event', 1, 'An event of the install check', '<p>An event of the install check</p>',
	DATE_ADD(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 25 HOUR), '', '', 1, 1, 10, 'Reserve',
	(SELECT MIN(id) FROM products WHERE enabled = 1 AND selection_type = 'checkbox' AND form = 0 AND shippable = 0 AND price > 0),
	(SELECT MIN(page_id) FROM page WHERE page_type = 'shopping cart'), 1, 1;

SET @event = LAST_INSERT_ID();

INSERT INTO calendar_events_calendars_xref (calendar_event_id, calendar_id) SELECT @event, id FROM calendars;
