=== Seatora – Restaurant POS, Reservations & Kitchen Display ===
Contributors: taslimhossain
Tags: restaurant, pos, point of sale, table reservation, kitchen display
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run your restaurant floor from wp-admin: table POS, kitchen display, table reservations, customers and sales reports.

== Description ==

Seatora turns WordPress into the in-house system of a restaurant or café. Staff open it on a tablet, phone or computer and work in fast, touch-friendly screens inside wp-admin. Everything stays on your own site: no external service, no account, no monthly fee.

Seatora is for running the restaurant floor. It does not take online orders and does not handle delivery.

= POS =

* Dine-in on a floor map of your tables, or takeaway.
* Menu with categories, descriptions, photos, variations (for example half / full) and add-on groups with minimum and maximum choices.
* Send items to the kitchen in rounds; items already sent are locked.
* Move an order to another table, or merge two orders.
* Bill with service charge and tax (inclusive or exclusive), discounts (percentage or amount) and split payments with change for cash.
* Print bills, receipts and kitchen tickets on 80 mm receipt printers through the browser's print dialog.
* Voids, discounts and cancelled orders need a manager and are written to an activity log with the reason.

= Kitchen display =

* Live tickets grouped by order and round, with timers.
* Tap an item to start cooking, "All ready" to finish the round.
* Sound for new tickets.
* Mark a menu item sold out for today.

= Floor and tables =

* Areas (for example Ground floor, Rooftop) and tables with seat counts.
* Floor designer: drag tables into place, resize them and choose round, square or rectangle shapes.
* The POS floor map shows free, occupied, billed and reserved tables at a glance.

= Reservations =

* Staff take bookings in the POS: date, time and party size, then choose tables on the floor map.
* Big parties can have several tables of the same floor.
* Tables are shown as reserved shortly before a booking, and a booking can be seated straight into an order.
* Confirm, cancel or mark no-show; guests who gave an email address get a plain email when their booking is confirmed or cancelled.
* Bookings list in wp-admin with date filters, statuses and a details page with the booking's history.

= Customers and reports =

* Customers are saved by phone number from bookings and orders, with their visits and total spend.
* Works with the WordPress privacy tools: export and erase a customer's personal data by email.
* Orders list with filters and order details in wp-admin.
* Sales report: sales, paid orders, average bill, guests, discounts, service charge, tax, payment methods, cancellations, voided items and sales by day.

= Staff =

Every staff member signs in with their own WordPress account. Seatora adds four roles:

* **Restaurant Manager**: everything, including voids, discounts, cancels, reports and settings.
* **Cashier**: POS and payments.
* **Waiter**: POS without payments.
* **Kitchen Staff**: the kitchen display only.

Waiters, cashiers and kitchen staff go straight to their screen after they log in.

== Installation ==

1. Install Seatora from Plugins → Add New, or upload the plugin folder to `/wp-content/plugins/`, and activate it.
2. Go to **Seatora → Settings**: restaurant name, currency, tax, service charge, payment methods and receipt details.
3. Set the timezone in **Settings → General** to your restaurant's timezone. Bookings and business days use it.
4. Add your areas and tables under **Seatora → Tables**, and place them with the floor designer.
5. Add menu categories and items under **Seatora → Menu**.
6. Create a WordPress user for each staff member with one of the Seatora roles (Users → Add New).
7. Open **POS** on the counter or the waiters' tablets and **Kitchen** on the kitchen screen.

== Frequently Asked Questions ==

= Can customers order or book online? =

Not yet. In this version everything happens in wp-admin and is done by your staff: there is no public page, no online ordering and no delivery.

= Which printer do I need? =

Any printer your browser can print to. Bills, receipts and kitchen tickets are laid out for 80 mm receipt printers.

= Does Seatora send data to another service? =

No. All data is stored in your WordPress database. The only data that leaves your site is the booking emails, sent with WordPress's own mail function to guests who gave an email address (see Privacy below).

= Does it work on tablets and phones? =

Yes. The POS and kitchen screens are made for touch screens and work in any modern browser.

= Can I run several branches? =

One location per site for now.

= What happens to my data when I delete the plugin? =

It is kept, unless you turn on "Remove all data on uninstall" in Seatora → Settings first. Then deleting the plugin removes its tables, menu items, settings and roles.

== Privacy ==

Seatora stores the names, phone numbers and email addresses that staff enter for bookings and customers, in your own database. It does not connect to any external service and does not track visitors.

It sends booking emails: when a booking is confirmed or cancelled and the guest gave an email address, the guest gets a plain-text email with the date, time and party size. The email is sent from your site with WordPress's own mail function (`wp_mail`), through whatever mail setup your site uses, with the "Reply-to email" from Seatora → Settings as the reply address.

It suggests a text for your privacy policy page and supports the WordPress personal data export and erase tools.

== Screenshots ==

1. POS floor map: free, occupied, billed and reserved tables, kitchen progress per table and today's bookings on a timeline.
2. Taking an order: menu on the left, the table's ticket with item statuses, service charge and VAT on the right.
3. Choosing a size and extras for a menu item, with a note for the kitchen.
4. Kitchen display: live tickets per order and round with timers; tap "All ready" when a round is done.
5. Taking a payment: cash with change, card, or a part payment to split the bill.
6. Today's bookings in the POS: seat a guest, change tables or mark a no-show.
7. Floor designer: drag tables into place and choose round, square or rectangle shapes.
8. Reservations in wp-admin with date filters, status tabs and table assignment.
9. Orders list with filters, statuses and payment details.
10. Sales report: sales breakdown, payment methods, cancellations and sales by day.
11. Dashboard with today's numbers, recent orders and a getting-started checklist.
12. Menu item editor: description, price, variations and add-on groups.

== Changelog ==

= 0.1.0 =
* First release: POS, kitchen display, floor designer, reservations, customers and sales reports.
