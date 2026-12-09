=== SE Booking – Appointment Booking & Scheduling ===
Contributors: stridedge
Tags: booking, appointments, appointment booking, scheduling, booking calendar
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take appointment bookings in WordPress. Customers pick a service, staff member and time slot in a guided wizard, and pay at your location.

== Description ==

SE Booking adds an online booking system to your WordPress site. Set up your services and staff, publish the booking page with one shortcode, and customers book real available time slots without needing an account.

It suits salons, clinics, consultants, tutors, studios and any business that runs on appointments.

= What you get for free =

* **Guided booking wizard.** Customers choose a service, a staff member (or "any available"), a date and a time slot, then enter their details and confirm.
* **Services with their own rules.** Each service has its own duration, price and slot interval, such as 15, 30 or 60 minutes.
* **Staff.** Add team members and assign the services they provide.
* **Multiple locations.** Add every branch or venue, each with its own timezone. With more than one location, customers choose a location first and see only its services.
* **Weekly business hours.** Bookings are only offered when you are open.
* **Guest booking.** Customers book without creating a WordPress account.
* **Pay at location.** Take the booking now and collect payment in person.
* **Bookings and customers in the dashboard.** See every booking and customer, and update a booking's status.
* **Email confirmations.** Customers get a confirmation and a cancellation email, and you are notified of new bookings.
* **Your brand colours.** Match the booking wizard to your site.
* **Privacy tools.** Booking data is included in WordPress personal data export and erasure.

= Need more? SE Booking Pro =

[SE Booking Pro](https://sebookingpro.stridedge.com/pricing/) is a paid add-on that runs on top of this plugin. It adds PayPal checkout, QR codes with a front-desk check-in scanner, bookable resources such as rooms and courts, group bookings, a calendar view, closures, date-based special pricing, reports, reminder emails, reschedule links, an email template editor and customer booking history. Coupon and Tax add-ons are available for Pro.

The free plugin is complete on its own and never stops working.

== Installation ==

1. In your WordPress dashboard go to **Plugins → Add New**, search for "SE Booking" and click **Install Now**, then **Activate**.
2. Open **SE Booking** in the admin menu: add your location under **Locations** (one is created for you), then add your staff and services.
3. Set weekly business hours for each service.
4. Add the `[se_booking]` shortcode to any page to publish the booking wizard.
5. Make a test booking.

== Frequently Asked Questions ==

= Do customers need an account to book? =

No. Customers can book as guests with their name, email and phone number.

= Can customers pay online? =

The free plugin supports pay at location. Online payment with PayPal is part of SE Booking Pro.

= Does it work with my theme? =

The booking wizard is a shortcode, so it works on any page with any theme or page builder that supports shortcodes.

= Will I lose my data if I upgrade to Pro? =

No. SE Booking Pro is an add-on that uses the same bookings, services and settings.

= Does the plugin contact external servers? =

No. The free plugin makes no remote requests.

== Screenshots ==

1. The booking wizard: choose a date and an available time slot.
2. Booking summary and confirmation.
3. Services with duration, price and slot interval.
4. Bookings list in the dashboard.

== Changelog ==

= 1.0.2 =
* Fix: with "any available staff", the booking form no longer offers a time when none of the service's staff is free. Before, the customer could fill in everything and then see "No staff member is available" at the last step.

= 1.0.1 =
* Fix: erasing a person's data (Tools → Erase Personal Data) now covers all of their bookings, not only the first 50.
* Fix: the eraser now also removes booking notes, guest names, emails and phones, and the customer record on the Customers screen. Bookings are kept so reports stay correct.
* The personal data export now includes the customer record and each booking's name, phone and notes.

= 1.0.0 =
* First release on WordPress.org.
