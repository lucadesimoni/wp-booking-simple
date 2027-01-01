#!/usr/bin/env python3
"""Rebuild lang/*.pot and the German .po catalogs from the PHP source.

The template used to be maintained by hand, which is how 33 strings ended up
untranslated: extract-strings.php only listed them, nothing checked that the
catalogs kept up. This script closes that loop.

  1. reads every translatable string via tools/i18n/extract-strings.php,
  2. writes a fresh .pot,
  3. rewrites de_DE.po and de_CH.po, carrying over every existing translation
     verbatim and filling the gaps from NEW_TRANSLATIONS below,
  4. reports anything still untranslated (non-zero exit), so a future string
     cannot silently ship in English.

de_CH is de_DE in Swiss orthography: Switzerland does not use "ß".

Usage: python3 tools/i18n/build-catalogs.py
Then:  php tools/i18n/po2mo.php lang/wp-booking-simple-de_DE.po
"""

import json
import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
LANG = ROOT / "lang"
DOMAIN = "wp-booking-simple"

# Translations for strings that had none. Existing ones are reused from the
# current .po files and never overwritten here.
from informal import INFORMAL  # noqa: E402

NEW_TRANSLATIONS = {
    'Calendar tooltip for booked days': 'Kalender-Tooltip für belegte Tage',
    'Shown when a visitor points at or taps a booked day. Everyone who can open the calendar page sees it. Leave empty to show only "Already booked".': 'Erscheint, wenn jemand auf einen belegten Tag zeigt oder tippt. Sichtbar für alle, die die Kalenderseite öffnen können. Leer lassen, um nur «Bereits gebucht» anzuzeigen.',
    'Too short notice to book online: please contact us': 'Zu kurzfristig für die Online-Buchung: Bitte kontaktieren Sie uns',
    'New bookings': 'Neue Buchungen',
    'No new bookings': 'Keine neuen Buchungen',
    'Request': 'Anfrage',
    'Show all %d': 'Alle %d anzeigen',
    'New': 'Neu',
    'D, M j': 'D, j.n.',
    'For anything else about this stay, please contact us.': 'Für alles Weitere zu diesem Aufenthalt kontaktieren Sie uns bitte.',
    'Please keep this link: with it you can view or cancel your booking, and correct the number of guests from the day of arrival.': 'Bitte bewahren Sie diesen Link auf: Damit können Sie Ihre Buchung ansehen oder stornieren und ab dem Anreisetag die Personenzahl korrigieren.',
    'Overview of unpaid bookings': 'Übersicht der offenen Buchungen',
    'right after the booking': 'direkt nach der Buchung',
    'when a booking is cancelled': 'wenn eine Buchung storniert wird',
    'some days before check-in': 'einige Tage vor der Anreise',
    'some days before check-out': 'einige Tage vor der Abreise',
    'when a guest corrects the numbers': 'wenn ein Gast die Personenzahl korrigiert',
    'Unpaid bookings {year} - {site_name}': 'Offene Buchungen {year} - {site_name}',
    'Dear {guest_name},\n\nHere is an overview of your {year} bookings that are not fully paid yet.\n\n{open_bookings}\n\n{payment_info}\n\nIf you have paid in the meantime, please ignore this message.\n\nThank you,\n{site_name}': 'Liebe/r {guest_name},\n\nhier eine Übersicht Ihrer Buchungen {year}, die noch nicht vollständig bezahlt sind.\n\n{open_bookings}\n\n{payment_info}\n\nFalls Sie in der Zwischenzeit bezahlt haben, betrachten Sie diese Nachricht bitte als erledigt.\n\nVielen Dank und herzliche Grüße\n{site_name}',
    'Bookings %1$d %2$s': 'Buchungen %1$d %2$s',
    '%1$s of %2$s paid': '%1$s von %2$s bezahlt',
    'Booking submitted successfully!': 'Buchung erfolgreich übermittelt!',
    'Nothing is unpaid here any more. Please reload the page.': 'Hier ist nichts mehr offen. Bitte laden Sie die Seite neu.',
    'The overview could not be sent. Check your email settings.': 'Die Übersicht konnte nicht gesendet werden. Bitte prüfen Sie die E-Mail-Einstellungen.',
    'Sent to %s.': 'An %s gesendet.',
    'Only in the overview of unpaid bookings:': 'Nur in der Übersicht der offenen Buchungen:',
    'Cancel this booking? The guest is not emailed (switched off in the settings).': 'Diese Buchung stornieren? Der Gast erhält keine E-Mail (in den Einstellungen ausgeschaltet).',
    'Automatic emails': 'Automatische E-Mails',
    'Only ticked emails are sent. Payment reminders and the overview of unpaid bookings are never sent on their own, only when you click Send.': 'Nur angekreuzte E-Mails werden verschickt. Zahlungserinnerungen und die Übersicht der offenen Buchungen gehen nie von selbst raus, sondern nur, wenn Sie auf Senden klicken.',
    'To the guest': 'An den Gast',
    'To you': 'An Sie',
    'When': 'Zeitpunkt',
    'Switched off at the moment: turn it on under Email.': 'Zurzeit ausgeschaltet: unter «E-Mail» einschalten.',
    'Used only when no content blocks are added above. Sent from the dashboard, per person and year.': 'Wird nur verwendet, wenn oben keine Inhaltsblöcke hinzugefügt sind. Versand über das Dashboard, pro Person und Jahr.',
    'Send an overview per person': 'Übersicht pro Person senden',
    'Each person gets one email with all unpaid bookings of a year. Choose the year:': 'Jede Person erhält eine E-Mail mit allen offenen Buchungen eines Jahres. Jahr wählen:',
    'One email per person with all unpaid bookings of %d, the total and the payment details. Nothing is sent before you click.': 'Eine E-Mail pro Person mit allen offenen Buchungen %d, dem Total und den Zahlungsangaben. Verschickt wird erst, wenn Sie klicken.',
    'Email %1$s the overview %2$d (%3$s, %4$s)?': 'Übersicht %2$d an %1$s senden (%3$s, %4$s)?',
    'No email address': 'Keine E-Mail-Adresse',
    'Send overview': 'Übersicht senden',
    'Sent on %s': 'Gesendet am %s',
    'Please keep this link: with it you can view, change or cancel your booking.': 'Bitte bewahren Sie diesen Link auf: Damit können Sie Ihre Buchung ansehen, ändern oder stornieren.',
    'Open my booking': 'Meine Buchung öffnen',
    "Required fields": "Pflichtfelder",
    "Please choose": "Bitte wählen",
    "Marked with * on the booking form. Grey ones are always needed. A field that is not shown is never required.": "Im Buchungsformular mit * markiert. Graue Felder braucht es immer. Ein ausgeblendetes Feld ist nie Pflicht.",
    "Paid on": "Bezahlt am",
    "Minimum price per night": "Mindestpreis pro Nacht",
    "Charged for a night when the guests add up to less. 0 for none.": "Gilt für eine Nacht, wenn die Gäste zusammen weniger ergeben. 0 für keinen.",
    "Guests must choose at least one owner.": "Gäste müssen mindestens einen Eigentümer wählen.",
    "By month": "Nach Monat",
    "Month of arrival": "Anreisemonat",
    "Days": "Tage",
    "At least %s per night": "Mindestens %s pro Nacht",
    "Required field": "Pflichtfeld",
    "Please fill in this field.": "Bitte ausfüllen.",
    "Please choose at least one.": "Bitte mindestens eine Auswahl treffen.",
    "Please check this number.": "Bitte diese Zahl prüfen.",
    "Please check: %s": "Bitte prüfen: %s",
    "Insights across all non-cancelled bookings. A stay over New Year counts for the year with more of its nights. The CSV export follows the selection below.": "Auswertung aller nicht stornierten Buchungen. Ein Aufenthalt über Neujahr zählt zum Jahr mit mehr seiner Nächte. Der CSV-Export folgt der Auswahl unten.",
    "Bookings %d": "Buchungen %d",
    "%1$s · as of %2$s": "%1$s · Stand %2$s",
    "Expected (%s)": "Erwartet (%s)",
    "Received (%s)": "Erhalten (%s)",
    "Open (%s)": "Offen (%s)",
    "Expected": "Erwartet",
    "Received": "Erhalten",
    "Open": "Offen",
    "Difference": "Differenz",
    "No bookings in this period.": "Keine Buchungen in diesem Zeitraum.",
    "Unpaid bookings": "Unbezahlte Buchungen",
    "No.": "Nr.",
    "Everything is paid.": "Alles ist bezahlt.",
    "Payments: expected and received": "Zahlungen: erwartet und erhalten",
    "Paid by": "Bezahlt mit",
    "By owner": "Nach Eigentümer",
    "By booking email": "Nach Buchungs-E-Mail",
    "By person": "Nach Person",
    "No email": "Ohne E-Mail",
    "No name": "Ohne Namen",
    "A booking with several owners counts for each of them; its amounts are shared equally.": "Eine Buchung mit mehreren Eigentümern zählt bei jedem; die Beträge werden gleichmäßig aufgeteilt.",
    "Y-m-d": "d.m.Y",
    "List every payment": "Alle Zahlungen auflisten",
    "Download PDF": "PDF herunterladen",
    "Statistics": "Statistik",
    "Payments": "Zahlungen",
    "Stay": "Aufenthalt",
    "Stay not over yet": "Aufenthalt noch nicht vorbei",
    "Total": "Total",
    "Form of address (German)": "Anrede",
    "Like the site language": "Wie die Sprache der Website",
    "Informal (du)": "Informell (Du)",
    "Formal (Sie)": "Formell",
    "For the calendar, form, booking page and standard emails. The rest of the site stays as it is.": "Gilt für Kalender, Formular, Buchungsseite und Standard-E-Mails. Der Rest der Website bleibt unverändert.",
    "Payable to:": "Zugunsten von:",
    "Bank:": "Bank:",
    "From the afternoon": "Ab Nachmittag",
    "Until the morning": "Bis Vormittag",
    "Arrival or departure day": "An- oder Abreisetag",
    "Free from the afternoon: arrival possible": "Ab Nachmittag frei: Anreise möglich",
    "Free until the morning: only departure possible": "Nur bis Vormittag frei: nur Abreise möglich",
    "Show title": "Titel anzeigen",
    "Show month and arrows": "Monat und Pfeile anzeigen",
    "Enter the owner names in the settings": "Eigentümernamen in den Einstellungen erfassen",
    "Imported: a single day in WP Booking System, taken over as one night.": "Importiert: im WP Booking System nur ein Tag, als eine Nacht übernommen.",
    "%1$s on %2$s": "%1$s am %2$s",
    "%d booking": ("%d Buchung", "%d Buchungen"),
    "Upcoming stays": "Kommende Aufenthalte",
    "Total bookings": "Buchungen insgesamt",
    "Today": "Heute",
    "Month": "Monat",
    "List": "Liste",
    "%d bookings changed.": "%d Buchungen geändert.",
    "%s open": "%s offen",
    "%s per night": "%s pro Nacht",
    "Add age group": "Altersgruppe hinzufügen",
    "Add booking": "Buchung hinzufügen",
    "Age groups for kids": "Altersgruppen für Kinder",
    "All": "Alle",
    "All owners": "Alle Eigentümer",
    "All years": "Alle Jahre",
    "Booking created.": "Buchung erstellt.",
    "Bulk actions": "Mehrfachaktionen",
    "Created": "Erstellt",
    "Current and upcoming": "Aktuell und kommend",
    "Default": "Vorgabe",
    "Email the confirmation to the guest": "Bestätigung per E-Mail an den Gast senden",
    "Export CSV (%d)": "CSV exportieren (%d)",
    "Filter bookings": "Buchungen filtern",
    "Free": "Gratis",
    "Kids by age group": "Kinder nach Altersgruppe",
    "Mark as paid": "Als bezahlt markieren",
    "Name": "Name",
    "Name, email, phone, note or #ID": "Name, E-Mail, Telefon, Notiz oder #ID",
    "Needs a bed": "Braucht ein Bett",
    "New booking": "Neue Buchung",
    "Only without age groups; each group has its own default number.": "Gilt nur ohne Altersgruppen; jede Gruppe hat ihre eigene Vorgabe.",
    "Optional, up to eight. Each group gets its own field on the booking form and its own price; 0 means free. Without groups the form has one \"Kids\" field. \"Needs a bed\" decides whether the group counts towards the maximum capacity.": "Optional, bis zu acht. Jede Gruppe erhält ein eigenes Feld im Buchungsformular und einen eigenen Preis; 0 bedeutet gratis. Ohne Gruppen hat das Formular ein einziges Feld «Kinder». «Braucht ein Bett» legt fest, ob die Gruppe zur maximalen Kapazität zählt.",
    "Pages": "Seiten",
    "Past": "Vergangen",
    "Past with open balance": "Vergangen, noch offen",
    "Permanently delete the selected bookings?": "Die ausgewählten Buchungen endgültig löschen?",
    "Price per night": "Preis pro Nacht",
    "Search bookings": "Buchungen suchen",
    "Select all": "Alle auswählen",
    "Select at least one booking and an action.": "Wählen Sie mindestens eine Buchung und eine Aktion.",
    "Please enter a name.": "Bitte geben Sie einen Namen ein.",
    "The number of beds: adults plus kids per night. Age groups without \"Needs a bed\" do not count.": "Die Anzahl Betten: Erwachsene plus Kinder pro Nacht. Altersgruppen ohne «Braucht ein Bett» zählen nicht.",
    "Used as long as no age groups are set up below.": "Gilt, solange unten keine Altersgruppen eingerichtet sind.",
    "Year": "Jahr",
    "e.g. Kids up to 6 years": "z. B. Kinder bis 6 Jahre",
    "Changes a booking: status (pending, confirmed, cancelled), owner, notes, payment_status, payment_method, amount_paid, paid_on (YYYY-MM-DD), total_price, and nightly_guests (people who actually stayed each night: {\"YYYY-MM-DD\": {\"adults\": n, \"kids\": n}} or, with age groups, {\"adults\": n, \"children\": {\"group key\": n}}}; the price is recalculated from the current rates, and the global rules apply: at least one adult and at most the capacity per night). Cancelling emails the guest and the change is recorded in the booking history.": "Ändert eine Buchung: Status (pending, confirmed, cancelled), Eigentümer, Notizen, payment_status, payment_method, amount_paid oder nightly_guests (tatsächliche Personen pro Nacht, auch nach Altersgruppe: {\"YYYY-MM-DD\": {\"adults\": n, \"children\": {\"Gruppe\": n}}}; der Preis wird daraus berechnet).",
    "Copies the bookings of WP Booking System. Without \"confirm\": true it only returns a preview. The old data is not changed, nothing is emailed, and bookings already imported are skipped.": "Übernimmt die Buchungen aus WP Booking System. Ohne \"confirm\": true wird nur eine Vorschau geliefert. Die alten Daten bleiben unverändert, es werden keine E-Mails verschickt, und bereits importierte Buchungen werden übersprungen.",
    "%1$s updated the guests per night - %2$s": "%1$s hat die Personen pro Nacht angepasst - %2$s",
    "%s entered how many people actually stayed each night.": "%s hat eingetragen, wie viele Personen pro Nacht tatsächlich übernachtet haben.",
    "Adults on %s": "Erwachsene am %s",
    "Kids on %s": "Kinder am %s",
    "Correct how many people actually stayed each night. Empty fields mean \"as booked\". Click \"Recalc\" to price the stay from these numbers.": "Korrigieren Sie, wie viele Personen pro Nacht tatsächlich übernachtet haben. Leere Felder bedeuten «wie gebucht». Mit «Neu berechnen» wird der Preis aus diesen Zahlen ermittelt.",
    "Guest nights": "Personen-Nächte",
    "Guests per night": "Personen pro Nacht",
    "Guests per night updated": "Personen pro Nacht angepasst",
    "New total:": "Neuer Gesamtbetrag:",
    "Night": "Nacht",
    "Per night:": "Pro Nacht:",
    "Please enter how many people actually stayed each night. The price is worked out from these numbers.": "Bitte tragen Sie ein, wie viele Personen pro Nacht tatsächlich übernachtet haben. Der Preis wird aus diesen Zahlen berechnet.",
    "Save guest numbers": "Personenzahl speichern",
    "Thank you! The guest numbers and the price have been updated.": "Vielen Dank! Personenzahl und Preis wurden aktualisiert.",
    "The guest numbers of this booking can no longer be changed here. Please contact us.": "Die Personenzahl dieser Buchung kann hier nicht mehr geändert werden. Bitte kontaktieren Sie uns.",
    "Total price: %1$s → %2$s": "Gesamtpreis: %1$s → %2$s",
    "Who stayed each night?": "Wer hat pro Nacht übernachtet?",
    "as booked": "wie gebucht",
    "j.n.": "j.n.",
    "Admin notification": "Benachrichtigung an die Verwaltung",
    "Arrival reminder": "Erinnerung vor der Anreise",
    "Booking confirmation": "Buchungsbestätigung",
    "Cancellation": "Stornierung",
    "Departure note": "Hinweis vor der Abreise",
    "Leave this field empty": "Dieses Feld leer lassen",
    "Payment reminder": "Zahlungserinnerung",
    "Preview an email": "E-Mail-Vorschau",
    "Preview sent to %s.": "Vorschau an %s gesendet.",
    "Send preview": "Vorschau senden",
    "Sends the saved template with an example booking (dates next month, current prices, attachments included) to the address above. Nothing is stored and no guest is emailed.": "Sendet die gespeicherte Vorlage mit einer Beispielbuchung (Daten im nächsten Monat, aktuelle Preise, mit Anhängen) an die Adresse oben. Es wird nichts gespeichert und kein Gast angeschrieben.",
    "The preview could not be sent. Check your email settings.": "Die Vorschau konnte nicht gesendet werden. Bitte prüfen Sie die E-Mail-Einstellungen.",
    "The request could not be sent. Please reload the page and try again.": "Die Anfrage konnte nicht gesendet werden. Bitte laden Sie die Seite neu und versuchen Sie es noch einmal.",
    "This booking can no longer be cancelled online. Please contact us.": "Diese Buchung kann nicht mehr online storniert werden. Bitte kontaktieren Sie uns.",
    "This booking has already been cancelled.": "Diese Buchung wurde bereits storniert.",
    "To change or cancel this stay now, please contact us.": "Um diesen Aufenthalt jetzt noch zu ändern oder zu stornieren, kontaktieren Sie uns bitte.",
    "Too many requests. Please try again in an hour or contact us directly.": "Zu viele Anfragen. Bitte versuchen Sie es in einer Stunde noch einmal oder kontaktieren Sie uns direkt.",
    "We arrive in the evening.": "Wir kommen am Abend an.",
    "Preview": "Vorschau",
    "%1$d bookings found: %2$d would be imported, %3$d were imported before.": "%1$d Buchungen gefunden: %2$d würden importiert, %3$d wurden bereits früher importiert.",
    "Add from media library": "Aus der Mediathek hinzufügen",
    "Also import trashed bookings (as cancelled)": "Auch gelöschte Buchungen importieren (als storniert)",
    "Attach": "Anhängen",
    "Attachments": "Anhänge",
    "Calculate prices with the current rates (otherwise the price stays 0)": "Preise mit den aktuellen Tarifen berechnen (sonst bleibt der Preis 0)",
    "Choose files to attach": "Dateien zum Anhängen auswählen",
    "Copies the bookings of WP Booking System into this plugin. The old data is not changed or deleted, nothing is emailed, and you can run it again safely: bookings already imported are skipped. Use \"Preview\" first and make a backup before importing.": "Übernimmt die Buchungen von WP Booking System in dieses Plugin. Die alten Daten werden weder verändert noch gelöscht, es werden keine E-Mails versendet, und Sie können den Import gefahrlos wiederholen: bereits importierte Buchungen werden übersprungen. Verwenden Sie zuerst „Vorschau“ und erstellen Sie vor dem Import ein Backup.",
    "Do not send reminders for moments that have already passed": "Keine Erinnerungen für bereits verstrichene Zeitpunkte senden",
    "Files from the media library (images or PDF), one URL per line, up to five and 10 MB in total. Use it for a payment QR code, a house guide or a checklist.": "Dateien aus der Mediathek (Bilder oder PDF), eine URL pro Zeile, bis zu fünf und insgesamt 10 MB. Verwenden Sie sie für einen Zahlungs-QR-Code, eine Hausanleitung oder eine Checkliste.",
    "I have a backup and want to import these bookings now.": "Ich habe ein Backup und möchte diese Buchungen jetzt importieren.",
    "Import": "Import",
    "Import bookings": "Buchungen importieren",
    "Import finished: %1$d imported, %2$d already imported before, %3$d skipped.": "Import abgeschlossen: %1$d importiert, %2$d bereits früher importiert, %3$d übersprungen.",
    "Import from WP Booking System": "Import aus WP Booking System",
    "Mark stays that already ended as paid": "Bereits beendete Aufenthalte als bezahlt markieren",
    "Only attach while the booking still has an outstanding balance": "Nur anhängen, solange die Buchung noch einen offenen Betrag hat",
    "Options": "Optionen",
    "Please tick the confirmation box to import.": "Bitte setzen Sie das Häkchen bei der Bestätigung, um zu importieren.",
    "Preview": "Vorschau",
    "Take the owner names from the old form (only while the owner list is empty)": "Besitzernamen aus dem alten Formular übernehmen (nur solange die Besitzerliste leer ist)",
    "The first five bookings, as they would be imported.": "Die ersten fünf Buchungen, wie sie importiert würden.",
    "invalid dates": "ungültige Daten",
    "no guest data": "keine Gästedaten",
    "other calendar": "anderer Kalender",
    "trashed": "gelöscht",
    "unknown status": "unbekannter Status",
    "%1$d blocked periods, last synced %2$s.": "%1$d gesperrte Zeiträume, zuletzt synchronisiert am %2$s.",
    "Calendar Sync": "Kalender-Sync",
    "Create a new secret address when saving (the old one stops working)": "Beim Speichern eine neue geheime Adresse erstellen (die alte funktioniert dann nicht mehr)",
    "Dates that are busy in another calendar (Google Calendar, Airbnb, Booking.com, ...) are blocked here too. Paste the iCal address of each calendar, one per line. Feeds are refreshed about once an hour.": "Termine, die in einem anderen Kalender belegt sind (Google Kalender, Airbnb, Booking.com, ...), werden auch hier gesperrt. Fügen Sie die iCal-Adresse jedes Kalenders ein, eine pro Zeile. Die Feeds werden etwa stündlich aktualisiert.",
    "Export bookings": "Buchungen exportieren",
    "Feed address": "Feed-Adresse",
    "Import calendars": "Kalender importieren",
    "Show guest names in the feed (otherwise only \"Booked\")": "Gästenamen im Feed anzeigen (sonst nur „Gebucht“)",
    "Subscribe to this address in Google Calendar, Apple Calendar or Outlook to see your bookings there. Anyone with the link can read it, so keep it private.": "Abonnieren Sie diese Adresse in Google Kalender, Apple Kalender oder Outlook, um Ihre Buchungen dort zu sehen. Jeder mit dem Link kann den Feed lesen, halten Sie ihn deshalb privat.",
    "The owner choice only appears when at least one name is listed; guests can tick several. Available in emails as {owner}.": "Die Auswahl der Besitzer erscheint nur, wenn mindestens ein Name eingetragen ist; Gäste können mehrere ankreuzen. In E-Mails verfügbar als {owner}.",
    "These feeds could not be read (the last good data is kept):": "Diese Feeds konnten nicht gelesen werden (die letzten guten Daten bleiben erhalten):",
    "iCal feed URLs": "iCal-Feed-URLs",
    "Arrival Reminder": "Erinnerung vor der Anreise",
    "Before you leave": "Vor der Abreise",
    "Before you leave - {site_name}": "Vor der Abreise - {site_name}",
    "Dear {guest_name},\n\nYour stay is coming up soon.\n\n{booking_details}\n\nPlease let us know about any changes or a cancellation as soon as possible.\n\n{manage_link}\n\nBest regards,\n{site_name}": "Liebe/r {guest_name},\n\nIhr Aufenthalt steht kurz bevor.\n\n{booking_details}\n\nBitte teilen Sie uns Änderungen oder eine Stornierung so bald wie möglich mit.\n\n{manage_link}\n\nMit freundlichen Grüßen,\n{site_name}",
    "Dear {guest_name},\n\nYour stay is almost over. On your booking page you can enter how many people stayed each night; the price is then worked out automatically.\n\n{manage_link}\n\n{payment_info}\n\nWe wish you a safe journey.\n\nBest regards,\n{site_name}": "Liebe/r {guest_name},\n\nIhr Aufenthalt geht bald zu Ende. Auf Ihrer Buchungsseite können Sie eintragen, wie viele Personen pro Nacht übernachtet haben; der Preis wird dann automatisch berechnet.\n\n{manage_link}\n\n{payment_info}\n\nWir wünschen Ihnen eine gute Heimreise.\n\nMit freundlichen Grüßen,\n{site_name}",
    "Departure Note": "Hinweis vor der Abreise",
    "Send automatically": "Automatisch senden",
    "Sent to the guest a number of days before check-in, with the calendar file attached.": "Wird dem Gast einige Tage vor dem Check-in gesendet, mit der Kalenderdatei im Anhang.",
    "Sent to the guest a number of days before check-out, for example to ask about changes and remind about payment.": "Wird dem Gast einige Tage vor dem Check-out gesendet, zum Beispiel um nach Änderungen zu fragen und an die Zahlung zu erinnern.",
    "Your stay is coming up": "Ihr Aufenthalt steht bevor",
    "Your stay is coming up - {site_name}": "Ihr Aufenthalt steht bevor - {site_name}",
    "days before check-in": "Tage vor dem Check-in",
    "days before check-out": "Tage vor dem Check-out",
    "from": "ab",
    "o'clock (site time)": "Uhr (Website-Zeit)",
    "Months shown:": "Angezeigte Monate:",
    "Use 1 in narrow sidebars.": "In schmalen Seitenleisten 1 verwenden.",
    "Show legend": "Legende anzeigen",
    "Show month dropdown": "Monatsauswahl anzeigen",
    "Maximum capacity (guests)": "Maximale Kapazität (Gäste)",
    "Default guests cannot exceed the maximum capacity.": "Die Standardanzahl Gäste darf die maximale Kapazität nicht überschreiten.",
    "The property can accommodate a maximum of %d guests. Please reduce the number of guests.": "Die Unterkunft bietet Platz für maximal %d Gäste. Bitte reduzieren Sie die Anzahl der Gäste.",
    "e.g. Example Street 1, 8000 Zurich": "z. B. Beispielstrasse 1, 8000 Zürich",
    "Bookings, settings and email templates of WP Booking Simple.": "Buchungen, Einstellungen und E-Mail-Vorlagen von WP Booking Simple.",
    "Changes a booking: status (pending, confirmed, cancelled), owner, notes, payment_status, payment_method, amount_paid, and nightly_guests (people who actually stayed each night: {\"YYYY-MM-DD\": {\"adults\": n, \"kids\": n}}; the price is recalculated from the current rates, and the global rules apply: at least one adult and at most the capacity per night). Cancelling emails the guest and the change is recorded in the booking history.": "Ändert eine Buchung: Status (pending, confirmed, cancelled), Eigentümer, Notizen, Zahlungsstatus, Zahlungsart, bezahlter Betrag und nightly_guests (tatsächlich anwesende Personen pro Nacht: {\"JJJJ-MM-TT\": {\"adults\": n, \"kids\": n}}; der Preis wird mit den aktuellen Tarifen neu berechnet, und die globalen Regeln gelten: mindestens ein Erwachsener und höchstens die Kapazität pro Nacht). Beim Stornieren erhält der Gast eine E-Mail, die Änderung wird im Buchungsverlauf festgehalten.",
    "Changes one or more settings or email templates. Pass only the options to change, keyed by option name (see get-settings). Unknown options are rejected.": "Ändert eine oder mehrere Einstellungen oder E-Mail-Vorlagen. Nur die zu ändernden Optionen übergeben, mit dem Optionsnamen als Schlüssel (siehe get-settings). Unbekannte Optionen werden abgelehnt.",
    "Get booking settings": "Buchungseinstellungen abrufen",
    "List bookings": "Buchungen auflisten",
    "Lists bookings, optionally filtered by status (pending, confirmed, cancelled) and a date range (YYYY-MM-DD).": "Listet Buchungen auf, optional gefiltert nach Status (pending, confirmed, cancelled) und Zeitraum (JJJJ-MM-TT).",
    "No settings given.": "Keine Einstellungen angegeben.",
    "Returns prices, stay rules, form fields, payment details and email templates (subjects and bodies).": "Gibt Preise, Aufenthaltsregeln, Formularfelder, Zahlungsdaten und E-Mail-Vorlagen (Betreff und Text) zurück.",
    "Unknown or protected settings: %s": "Unbekannte oder geschützte Einstellungen: %s",
    "Update a booking": "Buchung ändern",
    "Update booking settings": "Buchungseinstellungen ändern",
    "Jump to month": "Zum Monat springen",
    "Address in calendar entries": "Adresse in Kalendereinträgen",
    "An error occurred while calculating the price.": "Beim Berechnen des Preises ist ein Fehler aufgetreten.",
    "Button text": "Schaltflächentext",
    "Calendar Settings": "Kalendereinstellungen",
    "Form Settings": "Formulareinstellungen",
    "Nights:": "Nächte:",
    "Shown as the location of the calendar file (.ics) attached to booking emails.": "Wird als Ort der Kalenderdatei (.ics) angezeigt, die den Buchungs-E-Mails beiliegt.",
    "The availability calendar will appear here on the frontend.": "Der Verfügbarkeitskalender erscheint hier auf der Website.",
    "The booking form will appear here on the frontend.": "Das Buchungsformular erscheint hier auf der Website.",
    "Unable to calculate price.": "Der Preis konnte nicht berechnet werden.",
    "availability": "Verfügbarkeit",
    "booking": "Buchung",
    "calendar": "Kalender",
    "form": "Formular",
    "reservation": "Reservation",
    "%s (blocks)": "%s (Blöcke)",
    "Availability": "Verfügbarkeit",
    "Availability with call to action": "Verfügbarkeit mit Buchungsbutton",
    "Book now": "Jetzt buchen",
    "Book your stay": "Aufenthalt buchen",
    "Booking page": "Buchungsseite",
    "Check availability, pick your dates and send your request - the price is calculated while you fill in the form.":
        "Verfügbarkeit prüfen, Daten wählen und Anfrage senden – der Preis wird beim Ausfüllen des Formulars berechnet.",
    "Convert anyway": "Trotzdem umwandeln",
    "Converts pages built with Elementor into block editor pages (Gutenberg, Spectra, Astra). The original page is never changed: the converted page is saved as a new draft that you review and publish yourself. Elements without a block equivalent are listed and left out.":
        "Wandelt mit Elementor erstellte Seiten in Block-Editor-Seiten um (Gutenberg, Spectra, Astra). Die Originalseite wird nie verändert: Die umgewandelte Seite wird als neuer Entwurf gespeichert, den Sie selbst prüfen und veröffentlichen. Elemente ohne Block-Entsprechung werden aufgelistet und weggelassen.",
    "Create block draft": "Block-Entwurf erstellen",
    "Draft created.": "Entwurf erstellt.",
    "Edit the draft": "Entwurf bearbeiten",
    "Heading, intro and the booking form next to the availability calendar.":
        "Überschrift, Einleitung und das Buchungsformular neben dem Verfügbarkeitskalender.",
    "Left out": "Weggelassen",
    "Manage booking page": "Seite „Buchung verwalten“",
    "Migrate to blocks": "Zu Blöcken migrieren",
    "No pages built with Elementor were found.": "Es wurden keine mit Elementor erstellten Seiten gefunden.",
    "Page": "Seite",
    "(%d icon not carried over)": ("(%d Symbol nicht übernommen)", "(%d Symbole nicht übernommen)"),
    "Page not found.": "Seite nicht gefunden.",
    "The availability calendar with a button to the booking page - for the home page.":
        "Der Verfügbarkeitskalender mit Button zur Buchungsseite – für die Startseite.",
    "The page could not be converted.": "Die Seite konnte nicht umgewandelt werden.",
    "The page where guests look up, change or cancel their booking.":
        "Die Seite, auf der Gäste ihre Buchung aufrufen, ändern oder stornieren.",
    "This page uses elements that have no block equivalent.":
        "Diese Seite verwendet Elemente ohne Block-Entsprechung.",
    "Your booking": "Ihre Buchung",
    "%d adult": ("%d Erwachsener", "%d Erwachsene"),
    "%d kid": ("%d Kind", "%d Kinder"),
    "Accent color": "Akzentfarbe",
    "Booked color": "Farbe für belegte Tage",
    "Button background": "Hintergrund der Schaltfläche",
    "Button corner radius": "Eckenradius der Schaltfläche",
    "Button font size": "Schriftgröße der Schaltfläche",
    "Button hover background": "Hintergrund der Schaltfläche (Mauszeiger darüber)",
    "Button text color": "Textfarbe der Schaltfläche",
    "Day cell height": "Höhe der Tageszelle",
    "IBAN": "IBAN",
    "Kids Field": "Feld „Kinder“",
    "Last Name Field": "Feld „Nachname“",
    "Requiring a phone number only applies while the field is shown.":
        "Die Telefonpflicht gilt nur, solange das Feld angezeigt wird.",
    "Select a date": "Datum wählen",
    "Show a monthly availability calendar.":
        "Zeigt einen Monatskalender mit der Verfügbarkeit.",
    "Show the booking form with live price and availability.":
        "Zeigt das Buchungsformular mit Live-Preis und Verfügbarkeit.",
    "Show the last name field on the booking form.":
        "Das Feld „Nachname“ im Buchungsformular anzeigen.",
    "Show the number of kids on the booking form.":
        "Die Anzahl der Kinder im Buchungsformular anzeigen.",
    "Show the phone field on the booking form.":
        "Das Feld „Telefon“ im Buchungsformular anzeigen.",
    "Style": "Stil",
    "Title": "Titel",
    "Turn this off to ask for a first name only. Existing bookings keep the last name they were made with.":
        "Ausschalten, um nur nach dem Vornamen zu fragen. Bestehende Buchungen "
        "behalten den Nachnamen, mit dem sie erstellt wurden.",
    "With this off, every booking counts as adults only and the kid price is never applied.":
        "Ist dies ausgeschaltet, zählt jede Buchung nur Erwachsene und der "
        "Kinderpreis wird nie angewendet.",
    "Pricing, fields and booking rules are configured under WP Booking Simple → Settings.":
        "Preise, Felder und Buchungsregeln werden unter WP Booking Simple → "
        "Einstellungen konfiguriert.",
    "Please enter a valid Swiss/Liechtenstein IBAN (CH… or LI…) to enable TWINT / QR-bill payments.":
        "Bitte geben Sie eine gültige Schweizer oder Liechtensteiner IBAN "
        "(CH… oder LI…) ein, um Zahlungen per TWINT / QR-Rechnung zu "
        "aktivieren.",
    "Booking #%1$d %2$s %3$s": "Buchung Nr. %1$d %2$s %3$s",
    "Dear {guest_name},\n\nThank you for your booking! We are pleased to confirm your reservation.\n\n"
    "{booking_details}\n\n{payment_info}\n\nYou can manage or cancel your booking using the link below:\n\n"
    "{manage_link}\n\nWe look forward to welcoming you!\n\nBest regards,\n{site_name}":
        "Liebe/r {guest_name},\n\nvielen Dank für Ihre Buchung! Wir freuen uns, "
        "Ihre Reservierung zu bestätigen.\n\n{booking_details}\n\n{payment_info}\n\n"
        "Sie können Ihre Buchung über den folgenden Link verwalten oder "
        "stornieren:\n\n{manage_link}\n\nWir freuen uns darauf, Sie begrüßen zu "
        "dürfen!\n\nMit freundlichen Grüßen,\n{site_name}",
    "Button typography": "Typografie der Schaltfläche",
    "Colors": "Farben",
    "Form background": "Hintergrund des Formulars",
    "Form padding": "Innenabstand des Formulars",
    "Form shadow": "Schatten des Formulars",
    "Plugin colors (dark red)": "Plugin-Farben (Dunkelrot)",
    "Theme colors": "Theme-Farben",
    "Theme colors use your theme's brand color, buttons and heading font: the Astra global palette and Customizer buttons, Elementor's global colors, or a block theme's palette. Colors set on a block or Elementor widget still take precedence.":
        "Theme-Farben übernehmen die Markenfarbe, die Schaltflächen und die "
        "Überschriftenschrift Ihres Themes: die globale Astra-Palette und die "
        "Customizer-Schaltflächen, die globalen Farben von Elementor oder die "
        "Palette eines Block-Themes. Farben, die an einem Block oder "
        "Elementor-Widget gesetzt sind, haben weiterhin Vorrang.",
    "Title color": "Farbe des Titels",
    "Title typography": "Typografie des Titels",
    "e.g. Example Bank": "z. B. Musterbank",
    "e.g. Pay with TWINT": "z. B. Mit TWINT bezahlen",
    "WP Booking Simple could not display this element. Details are in the PHP error log (with WP_DEBUG enabled).":
        "WP Booking Simple konnte dieses Element nicht anzeigen. Details stehen im PHP-Fehlerprotokoll (mit aktiviertem WP_DEBUG).",
    "WP Booking Simple could not start and has been paused for this request; the rest of the site is unaffected. With WP_DEBUG enabled, the PHP error log shows why.":
        "WP Booking Simple konnte nicht starten und wurde für diesen Aufruf angehalten; der Rest der Website ist nicht betroffen. Mit aktiviertem WP_DEBUG zeigt das PHP-Fehlerprotokoll den Grund.",
    "WP Booking Simple is active twice (two copies of the plugin are installed). Only the first copy is running; deactivate and delete the other one.":
        "WP Booking Simple ist doppelt aktiv (zwei Kopien des Plugins sind installiert). Nur die erste Kopie läuft; bitte die andere deaktivieren und löschen.",
    "WP Booking Simple needs PHP 7.2 or later (this site runs %s) and has not been loaded.":
        "WP Booking Simple benötigt PHP 7.2 oder neuer (diese Website nutzt %s) und wurde nicht geladen.",
    "WP Booking Simple needs WordPress 6.5 or later (this site runs %s) and has not been loaded.":
        "WP Booking Simple benötigt WordPress 6.5 oder neuer (diese Website nutzt %s) und wurde nicht geladen.",
}


def po_escape(text):
    return (
        text.replace("\\", "\\\\")
        .replace('"', '\\"')
        .replace("\n", "\\n")
        .replace("\t", "\\t")
    )


def po_unescape(text):
    out, i = [], 0
    while i < len(text):
        ch = text[i]
        if ch == "\\" and i + 1 < len(text):
            nxt = text[i + 1]
            out.append({"n": "\n", "t": "\t", '"': '"', "\\": "\\"}.get(nxt, nxt))
            i += 2
        else:
            out.append(ch)
            i += 1
    return "".join(out)


def parse_po(path):
    """Return {msgid: msgstr_or_tuple_of_plural_forms}."""
    if not path.exists():
        return {}
    entries, cur, key = {}, {}, None
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#"):
            if not line:
                _flush(entries, cur)
                cur, key = {}, None
            continue
        m = re.match(r'^(msgid|msgid_plural|msgctxt|msgstr(?:\[\d+\])?)\s+"(.*)"$', line)
        if m:
            key = m.group(1)
            cur[key] = cur.get(key, "") + po_unescape(m.group(2))
            continue
        m = re.match(r'^"(.*)"$', line)
        if m and key:
            cur[key] += po_unescape(m.group(1))
    _flush(entries, cur)
    entries.pop("", None)
    return entries


def _flush(entries, cur):
    mid = cur.get("msgid")
    if not mid:
        return
    if "msgid_plural" in cur:
        forms = [cur.get(f"msgstr[{i}]", "") for i in (0, 1)]
        if any(forms):
            entries[mid] = tuple(forms)
    elif cur.get("msgstr"):
        entries[mid] = cur["msgstr"]


HEADER = '''msgid ""
msgstr ""
"Project-Id-Version: WP Booking Simple\\n"
"Report-Msgid-Bugs-To: \\n"
"MIME-Version: 1.0\\n"
"Content-Type: text/plain; charset=UTF-8\\n"
"Content-Transfer-Encoding: 8bit\\n"
"Language: {lang}\\n"
"Language-Team: {team}\\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\\n"
"X-Domain: {domain}\\n"
'''


def render(entries, translations, lang, team):
    out = [HEADER.format(lang=lang, team=team, domain=DOMAIN)]
    for e in entries:
        mid, plural = e["msgid"], e.get("plural")
        tr = translations.get(mid)
        out.append("")
        if e.get("context"):
            out.append(f'msgctxt "{po_escape(e["context"])}"')
        out.append(f'msgid "{po_escape(mid)}"')
        if plural:
            out.append(f'msgid_plural "{po_escape(plural)}"')
            forms = tr if isinstance(tr, tuple) else ("", "")
            out.append(f'msgstr[0] "{po_escape(forms[0])}"')
            out.append(f'msgstr[1] "{po_escape(forms[1])}"')
        else:
            text = tr if isinstance(tr, str) else ""
            out.append(f'msgstr "{po_escape(text)}"')
    return "\n".join(out) + "\n"


def swiss(value):
    if isinstance(value, tuple):
        return tuple(v.replace("ß", "ss") for v in value)
    return value.replace("ß", "ss")


def main():
    raw = subprocess.run(
        ["php", "tools/i18n/extract-strings.php"],
        cwd=ROOT, capture_output=True, text=True, check=True,
    ).stdout
    entries = json.loads(raw)

    # The formal (Sie) text is the source of truth. The first run after the
    # split still finds it in de_DE.po, which used to be formal.
    formal_po = LANG / f"{DOMAIN}-de_DE_formal.po"
    existing = parse_po(formal_po if formal_po.exists() else LANG / f"{DOMAIN}-de_DE.po")
    formal = dict(existing)
    for mid, tr in NEW_TRANSLATIONS.items():
        formal.setdefault(mid, tr)

    # Informal (du) text: the formal text with the INFORMAL overrides on top.
    informal = dict(formal)
    informal.update(INFORMAL)

    (LANG / f"{DOMAIN}.pot").write_text(
        render(entries, {}, "", "LANGUAGE <LL@li.org>"), encoding="utf-8"
    )
    variants = (
        ("de_DE", informal, False, "German (informal, du)"),
        ("de_DE_formal", formal, False, "German (formal, Sie)"),
        ("de_CH_informal", informal, True, "German (Switzerland, informal, du)"),
        ("de_CH", formal, True, "German (Switzerland, formal, Sie)"),
        ("de_AT", formal, False, "German (Austria, formal, Sie)"),
    )
    for locale, table, ch, team in variants:
        table = {k: swiss(v) for k, v in table.items()} if ch else table
        (LANG / f"{DOMAIN}-{locale}.po").write_text(
            render(entries, table, locale, team), encoding="utf-8"
        )

    missing = [e["msgid"] for e in entries if not formal.get(e["msgid"])]
    # A formal string that addresses the reader needs a du counterpart.
    sie = re.compile(r"\b(Sie|Ihre[nrms]?|Ihr|Ihnen)\b")
    unfamiliar = [
        e["msgid"] for e in entries
        if e["msgid"] not in INFORMAL
        and any(sie.search(x) for x in (formal.get(e["msgid"]) if isinstance(formal.get(e["msgid"]), tuple) else (formal.get(e["msgid"]) or "",)))
    ]
    print(f"Strings: {len(entries)}   übersetzt: {len(entries) - len(missing)}   fehlend: {len(missing)}")
    for m in missing:
        print("  FEHLT:", m[:100])
    for m in unfamiliar:
        print("  DU FEHLT:", m[:100])
    missing += unfamiliar
    return 1 if missing else 0


if __name__ == "__main__":
    sys.exit(main())
