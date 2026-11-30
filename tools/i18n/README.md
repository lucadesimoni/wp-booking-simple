# Translations (i18n)

The plugin's translatable strings use the text domain `wp-booking-simple`
and are loaded from `lang/` (see the `Domain Path` header and
`load_plugin_textdomain()` call).

## Files in `lang/`

- `wp-booking-simple.pot` — template with every source string.
- `wp-booking-simple-de_DE.po` / `.mo` — German, informal (du).
- `wp-booking-simple-de_DE_formal.po` / `.mo` — German, formal (Sie).
- `wp-booking-simple-de_CH_informal.po` / `.mo` — Swiss German, informal (du), `ss` instead of `ß`.
- `wp-booking-simple-de_CH.po` / `.mo` — Swiss German, formal (Sie), `ss` instead of `ß`.
- `wp-booking-simple-de_AT.po` / `.mo` — Austrian German, formal (Sie).

The formal and informal registers follow WordPress' own locales (Settings →
General → Site Language: *Deutsch*, *Deutsch (Sie)*, *Deutsch (Schweiz)*,
*Deutsch (Schweiz, Du)*).

WordPress loads the `.mo` matching the site language (Settings → General →
Site Language). Set it to *Deutsch* (`de_DE`) or *Deutsch (Schweiz)* (`de_CH`)
to see the German UI and emails.

## Editing a translation

The `.po` files are the source of truth. Edit the `msgstr` lines, then
recompile the `.mo` (no gettext tooling required):

```
php tools/i18n/po2mo.php lang/wp-booking-simple-de_DE.po
```

## Adding a new language

Copy `wp-booking-simple.pot` to
`lang/wp-booking-simple-<locale>.po`, translate the `msgstr` entries,
then run `po2mo.php` on it.

## Regenerating the template after code changes

```
python3 tools/i18n/build-catalogs.py
for l in de_DE de_DE_formal de_CH de_CH_informal de_AT; do php tools/i18n/po2mo.php lang/wp-booking-simple-$l.po; done
```

`build-catalogs.py` re-reads every translatable string from the source (via
`extract-strings.php`), rewrites the `.pot`, and rewrites both German `.po`
files — carrying existing translations over untouched and filling gaps from
its `NEW_TRANSLATIONS` table. It **exits non-zero and names any string that
still has no translation**, so a new string cannot quietly ship in English.

Add the German text for new strings to `NEW_TRANSLATIONS` in that script (or
edit the `.po` directly and re-run it; existing translations always win).

The **formal** text (`de_DE_formal.po`) is the source of truth. The informal
text is the same, except for the strings listed in `tools/i18n/informal.py`
(those that address the reader). The script exits non-zero when a formal string
that says Sie/Ihr has no du counterpart there. The Swiss files are generated
with `ß` replaced by `ss`.

The template used to be maintained by hand, which is how 33 strings ended up
untranslated at once — `extract-strings.php` listed them but nothing checked
that the catalogs kept up. Run the script instead of editing the `.pot`.
