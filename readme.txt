=== WebQuick Bookings ===
Contributors: rankifysa
Tags: booking, appointments, reservations, calendar, scheduling
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A date-first booking system for appointments, stays, rentals, classes and more. Customers pick a date, see what is free and book.

== Description ==

WebQuick Bookings is a booking system that works for any business that takes bookings by the day: appointments by the day, accommodation and holiday bookings, rentals and equipment hire, venues, tours, classes and workshops. It turns the usual flow around: customers choose their **date first**, then see only what is actually free for that date, fill in your form and check out.

The plugin has no industry built in. The words ("Booking", "guests", "start date", "day"), the step titles and the colours are all settings, so it takes on the style of your website.

**How the booking steps work**

1. **Choose a date** (or a start and end date) on a calendar that greys out what is fully booked, closed or outside your booking window.
2. **Choose what to book**: only items that are free for those dates are shown, with the price.
3. **Your details**: name, email, phone and any custom fields you create.
4. **Checkout**: pay by bank transfer or pay later, or use an online payment add-on.

**Features**

* Date-first flow with live availability, several identical units per item, and bookings that can start on the day another ends
* Date range or one-date style
* Rename everything customers read: what is booked, guests, start and end labels, the unit of time and every step title
* Choose your colours to match your site
* Minimum notice, booking window and weekly closed days; blocked dates for one-off closures
* Custom fields builder for the details step (text, dropdown, checkbox, date and more)
* Bank transfer (dates are held while you wait for payment) and Pay later, both built in
* Online payments through separate add-on plugins (PayFast and PayPal add-ons exist; others are planned)
* Optional customer portal: customers log in to see their bookings, change their photo, details and password, and request a cancellation
* Booking dashboard, bookings list, manual bookings, month calendar, CSV export and "email the customer again"
* Editable email templates for the customer and for you
* Holds for unpaid bookings that release automatically
* WordPress privacy tools: personal data export, erase and suggested privacy policy text
* Built for add-ons: other plugins can add payment gateways, pricing rules, portal tabs and more

Hint: add the booking steps to any page with the shortcode `[webquick_bookings]`, and the customer portal with `[webquick_portal]`. Bookings > Settings > Shortcodes lists them all.

Bookings are made by date. Hour-by-hour time slots are not part of this version.

Everything above works on its own. Extra online payment methods are separate add-on plugins, listed under Bookings > Add-Ons. Nothing in this plugin is locked, limited or on a trial.

== Installation ==

1. Upload the plugin and activate it, or install it from the Plugins screen.
2. Go to **Bookings > Settings** and set your names, currency and colours.
3. Go to **Bookings > Bookable Items** and add your first item.
4. Go to **Bookings > Settings > Payments** and enter your bank details. Install a payment add-on if you want online payments.
5. Add `[webquick_bookings]` to a page.
6. Optional: under Bookings > Settings > Customer portal, enable the portal and create the portal page.

== Frequently Asked Questions ==

= Can I change the wording? =
Yes. Bookings > Settings > Wording lets you rename what is booked, the word for guests, the start and end labels, the unit of time and all four step titles.

= Does it support appointment time slots? =
Not in this version. Bookings are made by date: a range of days, or one date. Time slots are planned for a later version.

= Can I close certain days? =
Yes. Tick the weekdays you are closed under Settings > Booking rules, set a minimum notice and a booking window, and use Blocked dates for one-off closures.

= How are double bookings prevented? =
Availability is checked again at the moment the booking is saved, under a database lock. Dates are also held while a customer is paying.

= How long are dates held? =
30 minutes for online payments and 48 hours for bank transfers by default. Both are adjustable in Settings. Held bookings that are never paid are released automatically.

= Can I take online payments? =
Yes, with a payment add-on plugin. Each add-on adds its payment method to Bookings > Settings > Payments once activated. The add-ons list their own external service disclosures.

= How does the customer portal work? =
Turn it on under Bookings > Settings > Customer portal and use "Create a portal page". Customers create an account (or log in), confirm their email address through a link we email them, and then see every booking made with that address. They can change their name, phone, photo and password, and send a cancellation request (you decide what happens next). Customer accounts are ordinary WordPress users with a limited "Booking customer" role; they cannot enter wp-admin.

= Is it safe? Can someone see another person's bookings? =
A customer only sees bookings made with the email address on their own account, and only after confirming that address by clicking the link we send to it. Profile photos are checked, resized and re-saved as JPEGs. Passwords are handled by WordPress itself.

= Does the portal use Gravatar? =
No. Without an uploaded photo the portal shows the customer's initials, and no request is made to any outside avatar service.

= What personal data does the plugin store? =
For each booking: name, email, phone, dates, amount, payment method and any answers to your custom fields. If the portal is on, customer accounts also store a phone number and an optional profile photo. This plugin sends no data to external services. WordPress's Export and Erase Personal Data tools include this data; erasing anonymises the booking and keeps dates and amounts for your accounts. The plugin adds suggested text to your privacy policy page.

= Are there add-ons? =
Online payment methods (PayFast and PayPal) are separate add-on plugins from webquick.co.za. Each one appears under Bookings > Settings > Payments once activated. Bank transfer and Pay later are built in. The list is under Bookings > Add-Ons.

= Can other plugins extend it? =
Yes, see the developer notes below.

== Screenshots ==

1. Step 1: customers choose their dates first.
2. Step 2: only the items that are free for those dates are shown.
3. Step 3: customer details, your own custom fields, and an optional tick box to create an account.
4. Step 4: checkout with your payment methods.
5. The optional customer portal: bookings, profile and password.
6. The bookings dashboard in your WordPress admin.
7. The calendar shows every booking and blocked date at a glance.
8. Bookable items with their price, units and guest limits.

== Developer notes ==

Add-ons can extend the plugin with these hooks.

Filters: `wqbk_payment_gateways`, `wqbk_installed_addons`, `wqbk_addons_catalog`, `wqbk_calculate_price`, `wqbk_capability`, `wqbk_rest_config`, `wqbk_validate_booking_request`, `wqbk_booking_data`, `wqbk_email_replacements`, `wqbk_sanitize_settings`, `wqbk_rate_limit`, `wqbk_portal_tabs`.

Actions: `wqbk_loaded`, `wqbk_admin_menu`, `wqbk_settings_form`, `wqbk_service_form_fields`, `wqbk_service_saved`, `wqbk_booking_detail`, `wqbk_booking_created`, `wqbk_booking_awaiting_payment`, `wqbk_booking_paid`, `wqbk_booking_confirmed`, `wqbk_booking_cancelled`, `wqbk_booking_status_changed`, `wqbk_portal_tab_content`, `wqbk_portal_booking_detail`.

To add a payment gateway, check that the constant `WQBK_API_VERSION` is defined, then on the `wqbk_loaded` action extend `Wqbk_Gateway` and register the class name with the `wqbk_payment_gateways` filter. Gateways that receive webhooks implement `handle_callback()`, reachable at `/wp-json/webquick-bookings/v1/gateway/<id>/callback`. The base class provides `callback_url()`, `return_url()` and `finalise_payment()`; `Wqbk_Bookings::get_gateway_data()` and `set_gateway_data()` store provider references on a booking.

== Changelog ==

= 1.1.0 =
* A shorter admin menu: Payments, Custom Fields and Shortcodes are now tabs on the Settings screen.
* Items are now always listed alphabetically.
* Menu and screen titles use capital letters on every word.
* New "Accounts at Checkout" setting in the Customer Portal section: off, ask the customer with a tick box, or create automatically. The customer gets a link to choose their own password and is never logged in automatically.
* Developers: small hooks so add-ons can add extras and change totals at checkout (JavaScript filters on the checkout step) and adjust an item's card in the search results (wqbk_search_service). No change for sites without add-ons.

= 1.0.0 =
* First release on WordPress.org.
* New indigo and orange look for the booking form, customer portal and admin screens.
* Neutral wording by default, and every customer-facing word is editable: what is booked, guests, start and end labels, duration, unit of time and step titles.
* Added a one-date booking style, minimum notice, booking window and weekly closed days.
* Added a built-in Pay later method.
* Added a CSV export of bookings and an "Email the customer again" action.
* Added a Shortcodes page and an Add-ons page.
* Items are now managed under "Bookable Items" so they cannot be confused with bookings.
* Added an optional customer portal: accounts with email confirmation, booking history and booking details, profile photo, name and phone, password change, and cancellation requests.
* The booking form is pre-filled for logged-in customers.
* Added a Booking customer role that keeps customers out of wp-admin.
* PayFast is now a separate add-on plugin, and PayPal is available as another. Payment add-ons register through the new gateway hooks and appear under Bookings > Settings > Payments.
* Bank transfer stays built in and is only offered once bank details are filled in.
* Bookings can now store payment provider references (used by payment add-ons).
* The Add-ons page lists the payment add-ons and whether they are active.
* Added a getting-started checklist on the dashboard.
* Added request limits on the booking, search and calendar endpoints, and length limits on booking form input.
* Payment gateway credentials are no longer loaded on every page request.

= 0.2.0 =
* Security hardening: permission and nonce checks on every admin action, sanitised input, escaped output, prepared database queries and validated REST arguments.
* Added WordPress privacy tools: personal data export, erase and suggested privacy policy text.
* Added hooks so add-ons can add payment gateways, pricing rules, settings and screens.
* Added a Settings link on the Plugins screen.
* Requires WordPress 6.2 or newer.

= 0.1.0 =
* First working version: date-first booking steps (dates, available items, details, checkout).
* Items with renamable labels, identical units, minimum and maximum length, and pricing per unit of time or flat rate.
* Availability with same-day turnover, blocked dates and automatic release of unpaid holds.
* Custom fields builder for the details step.
* PayFast checkout with server-confirmed payments, and bank transfer with emailed bank details.
* Admin dashboard, bookings list, manual bookings, month calendar and email templates.

== Upgrade Notice ==

= 1.0.0 =
First release on WordPress.org.
