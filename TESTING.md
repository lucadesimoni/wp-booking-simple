# Testing

## Automated

```bash
php tests/standalone/run.php
```

Runs without WordPress or a database: booking logic, merge tags, emails, block
and shortcode registration, translations and a few source-level guards (no
site-specific strings, no inline scripts). Exits non-zero on failure.

`tests/phpunit/` holds optional `WP_UnitTestCase` integration tests; see
[`tests/README.md`](tests/README.md).

## Manual check on a staging site

Before releasing, install the zip on a staging copy and go through this list.

**Setup**
- [ ] Activate the plugin; the "Book Now" and "Manage Booking" pages exist.
- [ ] Settings: prices, capacity, stay rules, sender address, calendar address.

**Front end** (check on a phone and a desktop)
- [ ] Calendar shows booked days; click a check-in, then a check-out; the dates
      appear in the form. Several months, side legend and month dropdown work.
- [ ] The form shows the live price and refuses overlapping dates and too many
      guests.
- [ ] A booking can be submitted and shows the confirmation panel.
- [ ] The manage link opens the booking; cancelling works; the QR / TWINT panel
      shows when payments are enabled.

**Email**
- [ ] Settings → Email Delivery → send a test email.
- [ ] Confirmation, admin notice, cancellation and reminder arrive, look right
      in your mail client and carry the `.ics` file; the cancellation file
      removes the calendar entry.

**Admin** (phone and desktop)
- [ ] Calendar, bookings list, dashboard, booking editor and all settings tabs
      render without overflow; status changes and payment edits save.

**Languages**
- [ ] Switch Site Language to German (du and Sie) and to Swiss German: screens,
      form, calendar, date picker and emails are translated.

**Other**
- [ ] `[wpbs …]` pages render while WP Booking System is deactivated.
- [ ] The block editor shows the Booking Form and Booking Calendar blocks.
