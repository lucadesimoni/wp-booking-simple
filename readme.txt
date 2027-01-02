=== WP Booking Simple ===
Contributors: lucadesimoni
Tags: booking, calendar, reservation, booking-system
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.2
Stable tag: 1.36.7
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

A simple, modern booking system for a single property: availability calendar, live-priced form, TWINT / QR-bill payments and well-designed emails.

== Description ==

WP Booking Simple is a clean and modern booking solution for WordPress. It provides a simple interface for managing bookings with the following features:

* Admin calendar overview: see every booking at a glance, colour-coded by status, with summary cards
* Insights dashboard: bookings per guest, owner usage, nights, revenue and payment breakdowns
* Per-booking payment tracking (status, method: Bank/TWINT/Cash, amount paid) with a full booking editor
* TWINT / Swiss QR-bill payments: guests pay the outstanding balance by scanning a QR code — free, no merchant account (just your IBAN)
* Change history: every later edit to a booking is recorded with who changed what, and when
* Bookings list with tabs, search, filters, sorting and bulk actions; add bookings yourself
* CSV export of bookings and payments (exactly what the list shows, or the dashboard's date range), ready for Excel
* Date-range filter on the dashboard, and a payment-reminder email with an outstanding-balance merge tag
* Frontend booking form with date selection
* No external CDN — date picker and calendar libraries are bundled with the plugin
* Price calculation based on number of adults and kids, with optional age groups for kids (own price, free of charge, with or without a bed)
* Email notifications for booking confirmations and cancellations
* Built-in SMTP delivery (e.g. Gmail / Google Workspace) with a test-email button for reliable sending
* Customizable email templates (subject and body) with merge tags
* Drag-and-drop email builder: arrange content blocks (text, heading, booking details, button, image, divider)
* Native Elementor widgets and Gutenberg blocks (also work in Spectra) under a "WP Booking Simple" category, plus shortcodes
* Removable booking-form fields: switch off last name, phone, kids, notes, the Owner dropdown or "Visitors welcome?" to ask guests only what you need
* Scheduled emails: a reminder before arrival and a note before departure, with days and hour you choose
* Import your bookings from WP Booking System (preview, repeatable, nothing is emailed)
* Attach images or PDFs (payment QR code, house guide) to each guest email, optionally only while a balance is owed
* Calendar sync: import iCal feeds (Google Calendar, Airbnb, Booking.com) to block dates; export your bookings as a private iCal feed
* Calendar (.ics) file attached to emails: address, link to the booking, a reminder the day before arrival, and a cancellation file that removes the entry again
* Emails that look right in Outlook and Gmail: your logo and brand colour, weekday dates, number of nights
* Calendar with one to three months side by side, a legend beside it and a month dropdown
* Answers the `[wpbs ...]` shortcode of WP Booking System while that plugin is not active, so existing pages keep working
* Manageable by AI tools such as WPVibe through the WordPress Abilities API (settings, email templates, bookings)
* Unique links for guests to manage or cancel their bookings
* Configurable booking rules: minimum/maximum stay, advance notice, booking window, default guests, required fields, and auto-confirm
* German in both registers: informal (du) and formal (Sie), plus Swiss and Austrian variants
* Built to coexist with opinionated themes (Astra / Astra Pro and others): the booking UI keeps its styling and the calendar stays selectable
* Modern, responsive design — including a mobile-friendly admin — that fits seamlessly into your website

Perfect for vacation rentals, hotels, or any accommodation booking needs.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New > Upload Plugin, or extract it to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress. On activation it automatically creates a "Book Now" page and a "Manage Booking" page, so everything works immediately.
3. Go to WP Booking Simple > Settings to configure pricing, email settings and the maximum capacity
4. To embed elsewhere, use the shortcode `[wp_booking_form_simple]` (form), `[wp_booking_calendar_simple]` (availability calendar) or `[wp_booking_manage_simple]` (management page), or add the "Booking Form" / "Booking Calendar" blocks when editing a page
5. Guests receive a confirmation email containing a unique magic link to the "Manage Booking" page where they can view or cancel their reservation

== Screenshots ==

1. Admin calendar view for managing bookings
2. Frontend booking form with modern design
3. Booking management page for guests

== Frequently Asked Questions ==

= How do I display the booking form? =

Activation creates a "Book Now" page for you. To place the form elsewhere, use the shortcode `[wp_booking_form_simple]` or the "Booking Form" block on any page or post.

= Can I embed the form on an existing page? =

Yes. You have three options: (1) drag the native "Booking Form" / "Booking Calendar" widgets onto the page in Elementor (look under the "WP Booking Simple" category); (2) add the "Booking Form" / "Booking Calendar" blocks in the WordPress block editor or Spectra (also under a "WP Booking Simple" category); or (3) use the shortcodes `[wp_booking_form_simple]` and `[wp_booking_calendar_simple]` anywhere, including a page builder's shortcode element (Divi, WPBakery, etc.). The required styles and scripts load automatically wherever the form or calendar is rendered. You can pass a custom heading, e.g. `[wp_booking_form_simple title="Reserve Your Stay"]`.

= Does it work with Elementor, Gutenberg and Spectra? =

Yes. The plugin registers native Elementor widgets ("Booking Form" and "Booking Calendar") and Gutenberg blocks of the same names, both grouped under a "WP Booking Simple" category so they are easy to find. Spectra (Ultimate Addons for Gutenberg) uses the standard block inserter, so the blocks appear there too. Each widget/block has a "Title" option. Both the Elementor widgets (Style tab) and the Gutenberg blocks (Colors panel) let you set the accent and button colours (form) or the accent and booked colours (calendar); the Elementor widgets also expose sizing controls (button font size/radius, calendar day-cell height). Everything else is configured under WP Booking Simple → Settings.

= How do guests manage their bookings? =

Guests receive an email with a unique magic link to the auto-created "Manage Booking" page (which uses the `[wp_booking_manage_simple]` shortcode), where they can view or cancel their booking.

= How do I set pricing? =

Go to Bookings > Settings in your WordPress admin and configure the price per adult and price per kid. Prices are calculated per night.

= Can I set booking rules like a minimum stay? =

Yes. Under WP Booking Simple > Settings you can configure the minimum and maximum stay (nights), the minimum advance notice and how far ahead guests may book, the default number of adults/kids on the form, which optional fields appear at all (last name, phone, kids, notes, owner, visitors welcome), whether the phone number is required, and whether new bookings are confirmed automatically. These rules are applied in the date picker and enforced again on the server.

= Do booking emails send automatically, and can I use Gmail? =

Yes. Confirmation and admin-notification emails are sent automatically when a booking is made (and a cancellation email when a booking is cancelled). By default they go through WordPress's standard mailer, which uses your server's mail and can be unreliable. Under WP Booking Simple > Settings you can enable SMTP and enter your mail server details to send through a real mailbox such as Gmail / Google Workspace. For Gmail use host smtp.gmail.com, port 587 (TLS), your full address as the username, and a Google "App Password" as the password. Use the "Send Test Email" button to confirm delivery.

= Does the confirmation email include a calendar invite? =

Yes. The booking confirmation (and the admin notification) include an .ics calendar attachment named booking-{id}.ics. Opening it adds an all-day event from check-in to check-out to Apple Calendar, Google Calendar, Outlook, etc.

= Can I customize the email templates? =

Yes. Under WP Booking Simple > Settings > Email Templates you can either edit the plain-text subject and body, or use the drag-and-drop builder to arrange content blocks (Text, Heading, Booking details, Button, Image, Divider). Drag a block by its handle to reorder it. Use merge tags such as {guest_name}, {check_in}, {check_out}, {guests}, {total_price}, {owner}, {visitors_welcome}, {booking_details} and {manage_link}, which are replaced with each booking's details. When a template has blocks, they are used; otherwise the plain-text body applies (clear it to restore the default).

= Can guests pay with TWINT? =

Yes, for free. Under Settings > General > TWINT / QR-bill Payments, enable QR payments and enter your Swiss/Liechtenstein IBAN and address. When a booking has an outstanding balance, the guest's manage-booking page shows a Swiss QR-bill (QR code) for that amount, which they scan with TWINT or any Swiss banking app to pay you directly. The same payment block (bank details, IBAN, amount, reference, QR code and a “Pay with TWINT” button) is shown right after checkout, on the manage-booking page, and — via the {payment_info} merge tag — in the confirmation email. This uses the standard Swiss QR-bill — no TWINT merchant account, no API and no transaction fees beyond a normal bank transfer. The QR generator is bundled with the plugin, so nothing is sent to an external service.

= Does it work with the Astra theme (and Astra Pro)? =

Yes. The booking form, buttons, dropdowns and the availability calendar are styled with wrapper-scoped CSS that keeps the plugin's look even when Astra (or Astra Pro) applies its own container-scoped button/input resets, and the calendar links are kept free of theme underlines. The calendar's interactive date selection (click check-in, then check-out) continues to work. The same hardening helps with other opinionated themes too.

= Can I add an Owner or other custom fields to the booking form? =

Yes. Under WP Booking Simple > Settings > Booking Form you can show an "Owner" dropdown (populated from a list of names you enter) and a "Visitors welcome?" yes/no field. Both are saved with the booking and available in emails as {owner} and {visitors_welcome}.

= Can I record payments and edit a booking after it is made? =

Yes. On WP Booking Simple > All Bookings, click "View / Edit" on any booking to open the editor. You can change every field — guest details, dates, guests, owner, price, status and notes — and record the payment status (Unpaid/Partial/Paid), the method (Bank, TWINT or Cash) and the amount paid. Availability is re-checked so you cannot create an overlap, and a "Recalc" button recomputes the price from the dates and guests. Every change is saved to a per-booking change history shown at the bottom of the editor, recording who changed what and when.

= Where can I see statistics about my bookings? =

Open WP Booking Simple > Dashboard for insights across all non-cancelled bookings: totals (bookings, nights, guests, revenue, collected and outstanding amounts), bookings per guest, owner usage, payments by method and bookings by month. Use the From/To filter to restrict everything to a check-in date range.

= Can I export my bookings, or send a payment reminder? =

Yes. The All Bookings and Dashboard screens have an "Export CSV" button that downloads the bookings with their payment details (amount paid, outstanding balance, status and method). On the bookings list the file holds exactly what the tab, search and filters show; on the Dashboard the export respects the active date range. To chase an unpaid balance, open a booking via "View / Edit" and click "Send payment reminder" — it emails the guest using the Payment Reminder template (editable under Settings > Email Templates), which supports an {amount_due} merge tag for the outstanding balance.

= Can it replace WP Booking System? =

For a single property, yes. While WP Booking System is not active, this plugin answers its `[wpbs ...]` shortcode: `display` (months shown), `start` (first weekday), `legend`, `legend_position`, `title`, `dropdown`, `history` and `form_position` are honoured, and the booking form is shown above or below the calendar. Other attributes are ignored. Existing bookings are not imported. Set the stay rules (for example a maximum of 14 nights) under Settings, then deactivate the old plugin.

= Can WPVibe or another AI tool manage the plugin? =

On WordPress 6.9 and later, yes. The plugin registers abilities (category "WP Booking Simple") to read and change settings and email templates, list bookings and update a booking's status, owner, notes and payment. They require the manage_options capability, use the plugin's own sanitising, record changes in the booking history, and never expose the SMTP password.

= Is the plugin available in German? =

Yes. A complete German translation ships with the plugin in both registers. Set Settings > General > Site Language to "Deutsch" (du), "Deutsch (Sie)" (Sie), "Deutsch (Schweiz)" (Sie) or "Deutsch (Schweiz, Du)" (du) and the admin screens, the booking form, the calendar and the emails appear in German. To adjust any wording, edit the .po file under /lang and recompile the .mo with tools/i18n/po2mo.php.

== External services ==

The plugin does not connect to any external service and sends no data off
your site:

* The date picker, availability calendar and QR-code generator are bundled
  and served from your own site (no CDN).
* The Swiss QR bill for TWINT / bank payments is generated in the guest's
  browser from the IBAN and address you enter.
* The optional "Pay with TWINT" button only links to the payment URL you
  configure; nothing is sent until the guest clicks it.
* Emails go through WordPress's mail function, or through the SMTP server you
  configure under Settings > Email. The SMTP password is stored encrypted.

== Changelog ==

= 1.36.7 =
* New - The calendar block can show up to three months side by side.
* Improved - With Astra, the calendar, form and booking page are flat with small corners, like the rest of the site.

= 1.36.6 =
* Improved - With "Theme colors", form fields and button text follow Astra too (background, border, corners, size and weight).
* Improved - The date picker uses the site's colors and heading font instead of its own greys.

= 1.36.5 =
* Improved - The calendar tooltip uses the colors and look of the calendar and your theme.

= 1.36.4 =
* New - Tooltip for booked days with your own text and placeholders, e.g. who is staying and for how long (Settings > Form). Empty by default.
* New - Calendar hints also appear when you tap a day, in the date fields too, and say when a date is too soon to book online.
* Improved - A booked stay is drawn as one continuous band, in the date fields as well.

= 1.36.3 =
* Security - Booking form: odd email addresses and names with web links are refused, so the confirmation cannot be used for spam.
* Security - The calendar file of a mail is kept under a random name until it is sent.

= 1.36.2 =
* New - The admin bar shows how many new bookings and open requests there are, and lists the latest.
* Fixed - A cancelled booking no longer says "Unpaid" on the booking page.
* Improved - Booking form: the price follows while the number of guests is typed, not only after leaving the field.

= 1.36.1 =
* Improved - Booking page: one line per night, shorter dates, and a hint that fits what the guest can still change.
* Improved - The hint after booking says exactly what the booking link is for.

= 1.36.0 =
* New - Every automatic email has its own switch under Settings > Email: booking confirmation, cancellation, arrival reminder and departure note for the guest, new booking and corrected guest numbers for you.
* New - Dashboard: send a person one email with all their unpaid bookings of a year, the total and the payment details. It is only sent when you click, and its text can be edited.
* Improved - Without the confirmation email the guest sees the link to their booking right after sending the form.
* Improved - Entering a booking yourself no longer sends you a notification about it.
* Fixed - Bookings list: cards fell apart on phones while WP Booking System was active, because both plugins used the same style names.

= 1.35.0 =
* New - Dashboard statistics by owner, booking email, person and month, with nights, days, guest nights, expected, received and open amounts.
* New - Booking form: required fields are marked with *, and every empty or wrong field is shown at once when sending. Which fields are required can be chosen in the settings.
* New - Optional minimum price per night.
* New - Day of payment, filled in by itself when a payment is recorded.
* New - Dashboard list of unpaid bookings, or of every payment expected against received.
* New - Yearly statement as a PDF file, with or without the list of every payment.
* New - Form of address for German sites: informal (du) or formal (Sie) under Settings > Booking form, independent of the site language.
* Improved - Booking page: one clear card with aligned details, and a quiet cancel button. The title can be changed or hidden (title="no").
* Improved - Payment box: amount, account holder, bank, IBAN and reference are labelled and aligned.
* Improved - With "Theme colors" every color of the guest pages comes from the theme, including status messages, badges, the cancel and the TWINT button.
* Improved - Emails: payment details are aligned like the booking details; the informal German texts greet by first name.
* Fixed - The QR code stays square on narrow phones, and is only shown when the account holder's postal code and town are set (banks require them).
* Fixed - The Swiss QR code uses the structured address that banks require since November 2025.

= 1.34.2 =
* Improved - Booking calendar in the admin: on phones and tablets the month stands above the arrows and the view buttons, and everything lines up on every screen size.
* Improved - Larger arrows in the public calendar on phones.
* Improved - The bookings list turns into cards while the table does not fit, and the dashboard and import page no longer cut off or overlap anything on small screens.
* Improved - The month dropdown of the public calendar now looks like the month title and sits between the arrows. It stays optional: a switch in the block, or dropdown="yes" / "no" in the shortcode.
* Fixed - The month list of the public calendar always shows the month on display.

= 1.34.1 =
* New - Stays run from the afternoon of arrival to the morning of departure, and the calendars show it: arrival and departure days are half coloured.
* Fixed - The form's date picker now offers the day on which the next guests arrive as a departure day.
* New - The title of the calendar and the booking form can be hidden, and so can the calendar's month bar: switches in the blocks, or title="no" and navigation="no" in the shortcodes.
* Improved - The calendar shows only the days and weeks of its month, and today is coloured like any other day when it is booked.
* Improved - With "Theme colors" the public calendar and form also follow Astra's background, text and border tones, not only its brand colour. Free days are plain again (the theme's background) instead of green. The admin keeps its own colours.

= 1.34.0 =
* New - Age groups for kids: set up as many as you need (up to eight) under Settings > General, each with its own name, price per night (0 = free), default number and whether it needs a bed. The booking form, guests per night, admin editor, emails, dashboard and export follow. Without groups everything stays as it was.
* New - Bookings list rebuilt: tabs (upcoming, past, open balance, pending, confirmed, cancelled), search, year and owner filters, sortable columns, pages, bulk actions, and cards on phones.
* New - Add a booking yourself: "Add booking" on the list and the calendar, or drag over free days in the calendar. The confirmation email is optional.
* New - The WP Booking System import is also available as an ability (preview first, then confirm). Single-day bookings are taken over as one night with a note instead of being skipped.
* Improved - Calmer calendars: soft pastel red and green for booked and free days and for booking statuses. Owners are picked from the list in the settings when editing a booking.
* Improved - The CSV export holds exactly what the list shows, has translated headings and opens correctly in Excel.
* Fixed - The calendar page in the admin stopped with an error since 1.31.0.
* Fixed - Bookings without an email address (e.g. imported ones) can be edited; statuses appear in the site language; stays imported as paid carry the paid amount.

= 1.33.0 =
* New - Guests per night: from the arrival day the guest can enter on their booking page how many adults and children actually stayed each night; the price is recalculated from these numbers and you get an email with the change.
* New - The booking editor in the admin has a "Guests per night" section to correct the numbers for any night; empty fields mean "as booked".
* New - The global rules still apply per night: at least one adult, at most the capacity, children only when the children field is on, prices from the settings. Once a booking is marked as paid, only the admin can change it.
* New - Merge tags {guests_per_night} and {guest_nights}; the default departure email links to the booking page. Dashboard card and CSV columns for guest nights; the booking history records the changes.
* Tweak - All emails (also those sent from an admin with another profile language, by the scheduler or on behalf of a guest) are written in the site language.

= 1.32.0 =
* Security - Booking form: spam protection (hidden trap field, minimum fill time, at most 5 bookings per hour and visitor), so the form cannot be abused to send emails to strangers.
* Security - Two guests sending the same dates at the same moment can no longer both get them (the check and the save run under a database lock).
* Security - Guests can cancel online only until the day before arrival and only once; afterwards the page asks them to get in touch.
* Security - The public calendar only accepts sensible date ranges and no longer reveals booking ids.
* Security - CSV export neutralises cells a spreadsheet would run as formulas; settings saving checks the user's rights itself.
* New - Email preview: send any email type (confirmation, admin notification, cancellation, payment reminder, arrival, departure) with an example booking to yourself (Settings > Email).
* New - The admin notification has the guest as Reply-To, so answering goes straight to them.
* Tweak - With "Theme colors", emails and booked days in the calendar use the Astra brand colour.
* Tweak - Cached pages: the calendar and the form fetch a fresh security token when the cached one has expired, instead of failing.
* Fix - Email subjects show names with "&" or quotes correctly.

= 1.31.1 =
* Tweak - Form field borders are stronger (better contrast) and the alternate surface colour is the same grey everywhere, in line with the site design system.

= 1.31.0 =
* 2026-12-07
* New: import bookings from WP Booking System (preview first, repeatable, no
  emails, old data untouched).
* New: attach images or PDFs from the media library to each guest email, optionally
  only while a balance is owed (payment QR code).

= 1.30.0 =
* 2026-12-07
* New: scheduled guest emails - arrival reminder and departure note, with days,
  hour, subject and content per email.
* New: calendar sync - import iCal feeds (Google Calendar, Airbnb, ...) to block
  dates, and export the bookings as a private iCal feed.
* New: several owners per booking (checkboxes).

= 1.29.3 =
* 2026-12-06
* Tweak: the Booking Calendar widget no longer draws a second card inside the
  sidebar, and its settings form gains months shown, legend and month dropdown.

= 1.29.2 =
* 2026-12-01
* Tweak: plugin author is now Outthinkx Communities.
* New: "Theme colors" also follows Astra's heading and body sizes, weight and
  text colour.
* Fix: with the legend beside the calendar, the month dropdown no longer squeezes
  the calendar into a narrow column and the legend sits next to it again.
* Fix: on phones the cards keep a small side margin instead of touching the edges.

= 1.29.1 =
* 2026-12-01
* Tweak: repository tidy-up (stale development notes and unused CI config removed,
  manual testing checklist added). No functional change.

= 1.29.0 =
* 2026-12-01
* Tweak: one consistent design across calendar, form and manage page (shared card,
  headings, controls and status colours), refined for phones; first/last name and
  email/phone share a row; the calendar legend sits inside the card.
* Tweak: admin screens follow the WordPress admin colour scheme, share one card
  and badge style, and the settings pages collapse properly on phones. Inline
  styles were moved into the stylesheet.
* Tweak: no site-specific placeholders; wording says "maximum capacity" and
  "property" instead of "chalet".
* Remove: the "Migrate to blocks" Elementor converter. Elementor widgets stay.
* Tweak: readme rewritten.

= 1.28.0 =
* 2026-11-30
* New: German in both registers - informal (du) and formal (Sie), Swiss and
  Austrian variants, chosen by the site language.
* New: Abilities API integration (WordPress 6.9+). AI tools such as WPVibe can read
  and change settings, email templates and bookings through the plugin's own
  validation: get-settings, update-settings, list-bookings, update-booking.

= 1.27.0 =
* 2026-11-30
* New: redesigned emails (Outlook-safe layout, logo, brand colour), richer .ics
  (address, link, reminder, status, cancellation file).
* Fix: complete German translation incl. calendar, date picker, statuses and
  block editor.
* New: `[wpbs ...]` compatibility shortcode that renders this plugin's calendar and
  booking form while WP Booking System is not active (display, start, legend,
  legend_position, title, form_position are honoured).
* New: calendar supports `months` (1-3), `legend`, `legend_position` ("side") and
  `first_day`.

= 1.26.1 =
* 2026-11-29
* Fix: Migrate to blocks keeps links (image and icon boxes, linked images, icons
  that link to files) and turns background images into Cover blocks.
* New: with Spectra Blocks active, Migrate to blocks builds sections, buttons and
  dividers with Spectra blocks and keeps everything else core Gutenberg.
* Fix: block attributes are escaped for block comments; Cover markup matches core.
* New: an element that cannot be converted leaves an invisible marker in the page.

= 1.26.0 =
* 2026-11-29
* New: "Migrate to blocks" turns Elementor pages into block editor pages
  (Gutenberg, Spectra, Astra) as a new draft; the original is never changed.
  Also available as `wp booking-simple migrate-elementor`.
* New: the converter also handles image boxes, icon boxes, icon lists and
  image carousels; decorative icons are not carried over.
* New: block patterns - Booking page, Availability with call to action,
  Manage booking page.
* Tweak: phpcs rules (phpcs.xml.dist); release check that both changelogs
  list the version being released.

= 1.25.0 =
* 2026-09-26
* Robustness: a failure inside the booking form, calendar, manage page, block,
  widget or Elementor widget can no longer take a page down; visitors see the
  rest of the page, editors see a short note, and the error is logged.
* The plugin shows an admin notice instead of a fatal error when two copies are
  active or WordPress/PHP are too old.
* The bundled date picker and calendar libraries now load under their own
  names, so another plugin shipping a different FullCalendar or flatpickr can
  no longer break the booking calendar.
* The date-picker styles only apply to the plugin's own date pickers.
* Front-end script: missing settings or a failing component no longer stop the
  rest.

= 1.24.0 =
* 2026-09-26
* Prepared for the WordPress.org plugin directory; no change for guests.
* Author is now Outthinkx Club.
* The SMTP password is now stored encrypted (AES-256-GCM, keyed from the
  site's wp-config.php salts). An existing password keeps working and is
  encrypted on the next settings save.
* The "Send test email" script moved from an inline <script> into admin.js.
* Settings placeholders are generic; plugin header gains License and a
  project Plugin URI; translations load on init.
* Readme: External services section.

= 1.23.0 =
* 2026-09-25
* Requires WordPress 6.5 or later (tested up to 7.1).
* New "Theme colors" scheme: follow the Astra palette and buttons, Elementor's global colors or a block theme's palette (Settings > Booking Form > Colors). The default look is unchanged.
* Fix: block color pickers now accept Astra / block-theme palette colors.
* Fix: a block's accent color no longer leaks into other forms on the page.
* Blocks: block API v3, wide/full alignment, anchor, margin and padding, live form preview in the editor. Legacy block names are editable again.
* Elementor: title/button typography, title color, form background, padding and shadow; widgets now re-initialise correctly in the Elementor editor.
* Full details in changelog.txt.

= 1.20.1 =
* 2026-07-10
* The classic "Booking Calendar" widget now uses the same interactive calendar as the block and shortcode (range selection, tooltips, static enqueued JS) — consistent behaviour and safe to place anywhere
* Multiple calendars can now coexist on one page (any mix of block, widget and shortcode)

= 1.20.0 =
* 2026-06-16
* Cleaner "Manage Booking" page: a clear status banner (confirmed / awaiting confirmation / cancelled), the booking reference, nights count and the payment status with any outstanding balance — alongside the existing TWINT/QR payment panel
* One-click German email templates: an "Insert German starter templates" button on Settings > Email Templates fills the guest confirmation, cancellation and payment-reminder emails with ready-made German wording (including the bank/QR payment block)

= 1.19.1 =
* 2026-06-16
* Added granular email merge tags — {payment_account}, {payment_bank}, {payment_iban} and {payment_twint} (clickable pay-link, configurable text) — so you can write your bank-details block in the email exactly as you want it

= 1.19.0 =
* 2026-06-16
* Payment info now appears right at checkout: after submitting a booking, the confirmation shows the Swiss QR code, your bank details (account holder, bank name, IBAN), the amount and reference, plus a "Pay with TWINT" button (when a TWINT pay link is configured)
* New configurable fields: Bank name and a TWINT Pay link URL (Settings > General > TWINT / QR-bill Payments)
* New {payment_info} email merge tag that outputs the bank details + IBAN + TWINT pay link; it is included in the default confirmation email

= 1.18.0 =
* 2026-06-16
* TWINT / Swiss QR-bill payment integration: when enabled, the guest's manage-booking page shows a Swiss QR code for the outstanding balance that they scan with TWINT or any Swiss banking app to pay. This is free — it only needs your IBAN, with no merchant account or transaction fees. Configure it under Settings > General > TWINT / QR-bill Payments
* The QR generator is bundled with the plugin (no external service), and the payload follows the Swiss Payment Standards QR-bill 2.0 format

= 1.17.0 =
* 2026-06-16
* The availability calendar now shows a tooltip on each day — "Available — click to select your dates", "Already booked", or "This date has already passed"
* Past dates are clearly deactivated (greyed, not selectable) on the calendar, in addition to the date picker

= 1.16.0 =
* 2026-06-16
* The Gutenberg "Booking Form" and "Booking Calendar" blocks now have a Colors panel (accent + button colours for the form; accent + booked colour for the calendar), applied per block instance — so you get the same styling options as Elementor without a page builder
* The Elementor widgets gained sizing controls too: button font size and corner radius (form), and day-cell height (calendar)

= 1.14.0 =
* 2026-06-15
* Theme compatibility hardening for Astra / Astra Pro (and other opinionated themes): the booking form, buttons, dropdowns and the availability calendar keep their intended look and behaviour even when the theme applies its own container-scoped button/input resets or forces link underlines
* The calendar's script is loaded as a proper asset (not inline), so it is unaffected by theme/page content filters

= 1.13.2 =
* 2026-06-15
* The booking calendar and date picker now start the week on Monday

= 1.13.1 =
* 2026-06-15
* Refreshed the availability calendar: removed the underlines from the day numbers and weekday headers, lighter grid, clearer selected range, and more compact cells that fit neatly on both desktop and mobile

= 1.13.0 =
* 2026-06-15
* Pick your dates straight on the availability calendar: click a check-in day, then a check-out day, and the stay is highlighted and filled into the form (price updates automatically). Booked and past days can't be selected, and you can't book across an existing reservation
* Booked dates are now greyed out in the date picker too, not just rejected on submit
* Dropdowns (Owner, Visitors welcome) now match the height of the other fields; tidied form-control styling for a consistent look that inherits your theme's fonts
* Fixed a long-standing issue where WordPress mangled the calendar's inline script, so calendar clicks now reliably drive the form

= 1.12.0 =
* 2026-06-14
* Friendlier booking confirmation: after a successful submission the form is replaced by a clear confirmation panel with a checkmark, a "what happens next" note (check your email / spam folder) and a "Book another stay" button, so guests are never left wondering whether it worked

= 1.11.0 =
* 2026-06-14
* Reorganised the Settings screen into tabs (General, Booking Rules, Booking Form, Email Delivery, Email Templates) so it is far easier to navigate; everything still saves with one button and the active tab is kept after saving
* Moved the "Send a Test Email" tool into the Email Delivery tab, next to the SMTP settings it relates to

= 1.10.0 =
* 2026-06-14
* Full German translation (de_DE and de_CH); set Settings > General > Site Language to German to use it. The .po/.mo and a .pot template ship in /lang
* Responsive admin: the bookings table scrolls on small screens instead of overflowing, the booking editor and dashboard stack to a single column, and stat cards/filters wrap on mobile

= 1.9.0 =
* 2026-06-12
* CSV export of all bookings and payments (ID, guest, dates, nights, guests, owner, status, total, amount paid, outstanding, payment status/method) from the All Bookings and Dashboard screens
* Dashboard date-range filter (by check-in); the CSV export respects the active range
* Payment-reminder email you can send to a guest from the booking editor, with a customisable template under Settings > Email Templates
* New {amount_due} merge tag for the outstanding balance, plus {payment_status}, {payment_method} and {amount_paid} added to the email merge-tag palette

= 1.8.0 =
* 2026-06-12
* Per-booking payment tracking: payment status (Unpaid/Partial/Paid), method (Bank/TWINT/Cash) and amount paid, shown as a Payment column on the bookings list
* Full booking editor: edit any field (guest, dates, guests, owner, price, payment, notes) from a modal, with availability re-checked and price recalculation
* Change history: every later edit is recorded with who changed what and when, shown as a timeline in the editor
* New Insights dashboard: KPIs (bookings, nights, guests, revenue, collected, outstanding), bookings per guest, owner usage, payments by method and bookings by month
* Added {payment_status}, {payment_method} and {amount_paid} email merge tags

= 1.7.0 =
* 2026-06-12
* Admin calendar overview: month/list views with bookings colour-coded by status, summary cards (upcoming/pending/confirmed/total), a legend, and it opens on the next upcoming booking
* Added an Owner column to the All Bookings table, plus Owner and "Visitors welcome?" in the booking details view
* Bundled Flatpickr and FullCalendar locally — the date picker and calendar no longer depend on an external CDN (works behind strict CSP / offline)

= 1.6.0 =
* 2026-06-12
* Drag-and-drop email template builder: arrange Text, Heading, Booking details, Button, Image and Divider blocks per email
* Configurable booking-form fields: new Owner dropdown (from a list you define) and a "Visitors welcome?" yes/no field, with {owner} and {visitors_welcome} merge tags
* Booking table gains owner and visitors_welcome columns (added automatically on upgrade)

= 1.5.0 =
* 2026-06-12
* Booking confirmation and admin emails now include an .ics calendar invite (booking-{id}.ics) so the stay can be added to any calendar
* Improved email styling for dark-mode clients (Outlook/Gmail): forced light color scheme and explicit inline colors

= 1.4.0 =
* 2026-06-12
* Customizable email templates: edit the subject and body of the confirmation, cancellation, and admin emails using merge tags
* Clear a template field and save to restore its default; guest-supplied values are escaped in emails

= 1.3.0 =
* 2026-06-12
* Built-in SMTP delivery so booking emails can be sent through Gmail / Google Workspace or any SMTP server
* Added a "Send Test Email" button in Settings with success/error feedback
* The configured From address/name now applies to all site mail; contextual reminder to enable SMTP

= 1.2.0 =
* 2026-06-11
* Configurable booking entry options: min/max stay, advance-notice and booking window, default guests, required phone, notes field toggle, and auto-confirm
* Stay-length and booking-window rules enforced in the date picker and server-side

= 1.1.1 =
* 2026-06-11
* Booking form/calendar can now be embedded on any existing page or page builder; assets load automatically wherever they render

= 1.1.0 =
* 2026-06-11
* Fixed activation fatal errors and a BOM issue that broke page headers
* Magic-link booking management now works out of the box (auto-created pages)
* Added a Booking Form block and admin Confirm/Cancel actions
* Booking assets now load only where needed
* Added automated tests and a build script

= 1.0.0 =
* 2025-11-28
* Initial release
* Admin calendar interface
* Frontend booking form
* Price calculation based on adults and kids
* Email notifications
* Booking management and cancellation system
