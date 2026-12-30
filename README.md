# zenX Display Logs

Admin log viewer for Zen Cart 2.0.0–2.2.3. Encapsulated plugin, no core edits.
Original zenX code.

## What it does

- **Tools > zenX Display Logs** lists every `.log` file in the store `logs/`
  folder — admin (`myDEBUG-adm-*.log`), catalog (`myDEBUG-*.log`) and other
  logs — newest first, with type, size, modified date and age. Filter by type
  or search the file name; the list paginates.
- **View** a log newest-first with entries grouped (stack traces stay with
  their entry), severity highlighting (fatal / warning / notice / deprecated /
  other), severity filter with counts, text search, and pagination
  (entries-per-page setting).
- **Redaction on by default** — passwords, tokens, API/private keys,
  Authorization headers and URL passwords are hidden in the displayed content.
  It can be toggled per view (with a warning banner when off) and the default
  is a setting. **Downloads are always redacted.**
- **Download** a single log (redacted, size-capped).
- **Delete** one log, delete logs older than a chosen number of days, or
  delete all logs — each with confirmation (delete-all also requires typing
  DELETE). Nothing is ever deleted automatically.
- **Auto-refresh** toggle on the list and viewer (interval is a setting).
- **Stats cards** — total log files by type, total size, fatal entries in
  logs touched today, and the age of the newest log.
- **Settings** (in the module and under Configuration > zenX Display Logs):
  enabled, entries per page, redact-by-default, keep-days default,
  show admin / catalog / other logs, auto-refresh seconds.

## Safety

- Only plain `.log` file names inside the store `logs/` folder can be viewed,
  downloaded or deleted. Path traversal (`../`, slashes) is rejected and
  symlinks resolving outside `logs/` are never followed or listed.
- Huge logs are tail-read with a cap (last 5 MB for viewing, 10 MB for
  download) so a runaway log cannot exhaust memory.
- All actions require a logged-in admin with access to the page; deletes and
  settings use the admin security token, and downloads check it too.
- Uninstall removes the settings and menu page only — log files are never
  touched by install or uninstall.

## Install

Upload the `ZenxDisplayLogs` folder to `zc_plugins/`, then install and enable
it in Admin > Modules > Plugin Manager. The admin page appears under
Tools > zenX Display Logs. It can coexist with other log viewers.

GPL-2.0. Original zenX code.

## v1.0.3 (2026-12-21)

admin layout cleanup — instant log search on list and viewer, zenX dark-mode readable entries/cards. Layout only — no settings, data or behavior changes.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
