# Changelog

## 1.1.1 (2026-12-23)

Fix:

- In windows narrower than about 1,650 pixels, which includes most laptops, the sheet made the page wider than the window. *Save*, *Export CSV* and *Import CSV* ended up outside it, and you had to scroll sideways to reach them. The sheet now keeps to the width of the page and scrolls its columns inside.

Nothing to do when upgrading.

## 1.1.0 (2026-11-29)

New:

- **Big saves in parts.** Changes are saved 100 entries per request (the `chunk` setting, `STATAMIC_SPREADSHEET_CHUNK`), and the Save button shows how far it has come. Statamic needs about 20 ms to save one entry, more on slow hosting, so 2,000 entries in one request could run past PHP's usual 30-second limit and leave some entries saved and some not. If a part fails, what was saved before it stays saved and the rest stays in the sheet. While the parts are sent, Discard, search, the site switch and CSV import wait, and Ctrl+S does not start a second save.
- Saving only looks for URL clashes when a change moves the entry to another URL.

Fixes:

- Dates with a time could not be saved: Statamic 6's date fieldtype refused the value the sheet sent. This also hit dates with the time hidden, because Statamic 6 saves those with a time by default. Dates now travel in the date fieldtype's own format and are shown and typed in the field's time zone (or the browser's), exactly like the entry form.
- Looking up pasted or imported ids only names entries, terms, assets and users that the field allows and the user may view. Before, anyone with the spreadsheet permission could read titles from collections they cannot open, and people's names and email addresses.
- With revisions on, the sheet shows the working copy: the version the entry page edits and the one a save goes to. Before, it showed the published version, so pending changes could be overwritten without being seen.
- With revisions on, *Published* is changed on the entry page, as in the entry form. Before, the sheet published directly, without a revision, and left the working copy behind.
- Switching site with unsaved changes now switches to the chosen site after *Discard*.
- A cell edited again while a save is running stays changed. Before, the second edit was lost.
- Keeping your changes when a search asks to discard them puts the search box back, so it matches the sheet. Before, the box kept the new search while the sheet showed the old rows.
- When an older search answers after a newer one, its rows no longer replace the newer results. The relationship picker has the same guard.
- The documentation link on Packagist pointed to a page that does not exist. The support address is support@karelialabs.com.

Nothing to do when upgrading.

## 1.0.0 (2026-10-20)

First release.

- Spreadsheet editor for any collection, with keyboard navigation, range selection, copy and paste with Excel and Google Sheets, and a fill handle.
- Editors for text, numbers, dates, toggles, options, and pickers for entries, terms, users and assets.
- Find and replace, CSV export and import, undo and redo.
- Changes are saved through each entry's blueprint validation, fieldtype processing, revisions and permissions, with errors shown on the cell.
- Multi-site support, *Edit in Spreadsheet* bulk action, *Use the spreadsheet* permission.
