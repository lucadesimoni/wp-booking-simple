# WP Booking Simple

A simple, modern booking system for WordPress, built for a single property such
as a holiday home, chalet or apartment. It has an availability calendar, a
live-priced booking form, Swiss payment (TWINT / QR-bill) and email notifications.
Guests manage their own booking through a secure magic link, **no WordPress
account required**.

Requires WordPress 6.5+ and PHP 7.2+. The current version is in
[`wp-booking-simple.php`](wp-booking-simple.php) and the
[changelog](changelog.txt).

Download the latest `wp-booking-simple.zip` from the
[**Releases page**](https://github.com/lucadesimoni/wp-booking-simple/releases/latest).

## Features

- **Availability calendar**: interactive calendar (FullCalendar) with one to
  three months side by side, an optional month dropdown and a legend. Click a
  check-in, then a check-out; the dates flow straight into the booking form.
  Available as a block, an Elementor widget, a classic widget and a shortcode.
- **Booking form**: responsive form with live price and availability checks.
  Rules for minimum and maximum stay, advance notice, default guests and
  required fields are enforced in the browser and again on the server.
- **Swiss payments**: offer **TWINT** and a **Swiss QR-bill** at checkout and on
  the manage page. The QR code is generated locally, so no external service is
  involved.
- **Magic-link booking management**: every confirmation email carries a unique
  link where guests view their booking, see what is outstanding, pay or cancel.
- **Emails**: confirmation, cancellation, payment reminder and admin notice.
  Table-based layout that renders in Outlook and Gmail, your logo and brand
  colour, a drag-and-drop template builder and merge tags. A calendar file
  (`.ics`) is attached with the address, a link to the booking, a reminder the
  day before arrival and a cancellation file that removes the entry again.
- **Scheduled emails**: a reminder a number of days before arrival (with the
  calendar file) and a note before departure, each with its own days, hour and
  template. Sent by an hourly WP-Cron event, once per booking.
- **Attachments**: images or PDFs from the media library on each guest email,
  optionally only while a balance is owed (a payment QR code, a house guide).
- **Import**: copy the bookings of WP Booking System over (preview first,
  repeatable, no emails sent, old data untouched).
- **Calendar sync**: import iCal feeds (Google Calendar, Airbnb, Booking.com) so
  busy dates are blocked here too, and export your bookings as a private feed.
- **Payment tracking**: unpaid, partially paid, paid, refunded, with the
  outstanding balance for admin and guest, a change history per booking and CSV
  export.
- **Admin overview**: booking calendar, filterable list, insights dashboard and
  settings, all usable on a phone.
- **German in both registers**: informal (du) and formal (Sie), plus Swiss and
  Austrian variants, chosen by the site language.
- **Manageable by AI tools**: settings, email templates and bookings are
  exposed through the WordPress Abilities API (see below).
- **No external services**: every library (date picker, calendar, QR) is bundled.

## Installation

1. Download `wp-booking-simple.zip` (or build it with `./build.sh`).
2. In WordPress open **Plugins → Add New → Upload Plugin**, choose the zip and
   activate. A "Book Now" and a "Manage Booking" page are created for you.
3. Open **WP Booking Simple → Settings** and set:
   - price per adult and per kid (per night), optional age groups for kids with
     their own price, and the currency
   - maximum capacity and the stay rules
   - payment details (account name, IBAN, TWINT) for the QR-bill
   - sender name and address, and the admin notification address
   - the address that appears in calendar entries

## Placing the calendar and form

**Block (recommended).** Edit a page, click **+** and search for **Booking
Calendar** or **Booking Form** (category *WP Booking Simple*). Colours are set in
the block sidebar. The blocks also work in Spectra.

**Elementor widgets and the classic widget.** Both are available under the same
category and render the same calendar as the block.

**Shortcodes.**

```
[wp_booking_form_simple title="Book your stay"]
[wp_booking_calendar_simple months="2" legend_position="side" dropdown="yes"]
[wp_booking_calendar_simple title="no" navigation="no"]
[wp_booking_manage_simple]
```

| Calendar attribute | Values | Default |
|---|---|---|
| `title` | heading text, empty to hide | "Booking Calendar" |
| `months` | 1 to 3 months side by side | `1` |
| `legend` | `yes` / `no` | `yes` |
| `legend_position` | `bottom` / `side` | `bottom` |
| `first_day` | 0 (Sunday) to 6 | `1` (Monday) |
| `dropdown` | `yes` shows a month jump list | `no` |
| `history` | past months that can be browsed, `-1` for unlimited | `-1` |

## Replacing WP Booking System

While WP Booking System is not active, the plugin answers its `[wpbs …]`
shortcode, so existing pages keep working: `display` (months shown), `start`
(first weekday), `legend`, `legend_position`, `title`, `dropdown`, `history` and
`form_position` are honoured, and the booking form is rendered above or below the
calendar. Other attributes are ignored. The shortcode is never registered while
another plugin owns it, so the two cannot clash.

Existing bookings are not imported. Set the stay rules (for example a maximum of
14 nights) under **Settings**, then deactivate the old plugin.

## Guest booking management

Guests reach the manage page through the link in their confirmation email, for
example `yoursite.com/manage-booking/?token=…`. They see the status, reference,
nights, amount outstanding, a TWINT / QR payment option and a cancel button.

## Email templates

**WP Booking Simple → Settings → Email Templates** has the plain-text editor and
the block builder. Merge tags include `{booking_details}`, `{payment_info}`,
`{manage_link}`, `{site_name}` and the payment tags (`{payment_iban}`,
`{payment_twint}`, …). "Insert German starter templates" fills the guest emails
with ready-made German text in the register that matches your site language.
The brand colour can be changed with the `wp_booking_simple_email_color` filter.

## Languages

Set **Settings → General → Site Language** to one of:

| Language | Style |
|---|---|
| Deutsch | du |
| Deutsch (Sie) | Sie |
| Deutsch (Schweiz) | Sie |
| Deutsch (Schweiz, Du) | du |
| Deutsch (Österreich) | Sie |

## Managing it with AI tools (WPVibe and others)

On WordPress 6.9+ the plugin registers abilities in the category *WP Booking
Simple*:

- `wp-booking-simple/get-settings` and `wp-booking-simple/update-settings`
- `wp-booking-simple/list-bookings`
- `wp-booking-simple/update-booking` (status, owner, notes, payment)

They need the `manage_options` capability, go through the plugin's own
sanitising, record changes in the booking history, and never expose the SMTP
password.

## How it works

1. A guest picks dates on the calendar and submits the form.
2. The price is calculated from the nights, adults and kids; availability is
   verified on the server.
3. A confirmation email goes out with the details, payment info, a calendar file
   and the management link.
4. The guest pays by TWINT or QR-bill and can view or cancel through the link.
5. The admin tracks everything in the calendar and list and records payments.

## Development

- **Tests:** `php tests/standalone/run.php` (no WordPress install needed); the
  manual staging checklist is in [`TESTING.md`](TESTING.md).
- **Build:** `./build.sh` creates `dist/wp-booking-simple.zip`.
- **Translations:** see [`tools/i18n/README.md`](tools/i18n/README.md). The formal
  text is the source; `tools/i18n/informal.py` holds the du variants.
- Text domain `wp-booking-simple`. Bookings live in a custom table.

## Releasing

1. Bump the version in `wp-booking-simple.php` (header and constant),
   `package.json`, `readme.txt` (`Stable tag`) and add a leading entry to
   `changelog.txt`.
2. Merge to `main`.
3. Run the **Release** workflow with the tag (for example `v1.29.0`). It checks
   that the versions match, builds the zip, extracts the changelog entry and
   publishes a GitHub Release with `wp-booking-simple.zip` attached.

## License

GPL-2.0-or-later.
