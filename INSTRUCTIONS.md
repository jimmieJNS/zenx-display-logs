# zenX Display Logs — Instructions

Version v1.0.0 · Zen Cart 2.0.0–2.2.3 · Encapsulated, no core edits.

## Install

1. Upload the `ZenxDisplayLogs` folder into your store's `zc_plugins/` folder.
2. In admin go to Modules > Plugin Manager, find **zenX Display Logs**,
   install it and enable it.
3. The page appears under **Tools > zenX Display Logs**. Settings also appear
   under Configuration > zenX Display Logs.

## Using it

- **Logs tab** — every `.log` file in `logs/`, newest first. The cards at the
  top show total files (admin / catalog / other), total size, fatal entries in
  logs touched today, and how old the newest log is. Search by file name or
  filter by type. Turn on auto-refresh to watch for new logs.
- **View** — click a file name. Entries are newest first and colour-banded by
  severity (red fatal, orange warning, blue notice, purple deprecated).
  Filter by severity (counts shown), search the text, and page through with
  the pagination. Entries per page is a setting.
- **Redaction** — passwords, tokens and keys are hidden by default. You can
  switch redaction off for one view (a warning banner shows); the default is
  controlled in Settings. Downloads are always redacted.
- **Download** — saves a redacted copy of one log.
- **Delete** — delete a single log from the list or the viewer (confirmation
  prompt). Housekeeping at the bottom of the Logs tab deletes logs older than
  a number of days (tick the confirm box), or deletes all logs (tick the box
  and type DELETE). Deletes cannot be undone and nothing deletes itself.
- **Settings tab** — enabled on/off, entries per page, redact-by-default,
  keep-days default for housekeeping, show admin/catalog/other logs, and the
  auto-refresh interval. When disabled, the list and viewer are blocked but
  Settings stays reachable so you can turn it back on.

## Notes

- Only files inside the store `logs/` folder are ever shown or touched.
  Symlinks pointing outside that folder are ignored.
- Very large logs show their last 5 MB in the viewer (10 MB in a download),
  with a note on screen.
- Uninstalling removes the menu page and settings only; your log files stay.

GPL-2.0. Original zenX code.

## v1.0.3 (2026-12-21)

admin layout cleanup — instant log search on list and viewer, zenX dark-mode readable entries/cards. Layout only — no settings, data or behavior changes.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
