<?php
return [
    'pluginVersion' => 'v1.0.4',
    'pluginName' => 'zenX Display Logs',
    'pluginDescription' => 'Admin log viewer for Zen Cart: browse the logs folder (myDEBUG admin/catalog logs and other .log files) with size, date and counts; view entries newest first with search, severity filter (fatal/warning/notice/deprecated), pagination and severity highlighting; passwords, tokens and keys are redacted in the display and in downloads by default; download a single log (redacted), delete one log, delete logs older than a chosen number of days, or delete all logs with confirmation; auto-refresh, dashboard stats (total size, fatal count today, newest log age) and settings. Path-traversal proof, never follows symlinks out of the logs folder, and huge logs are tail-read with a size cap. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.4 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.0.3 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility: installer configuration group/key helpers wrapped for 2.0.0 (helpers arrived in 2.0.1) and the 2.0.1 group signature; v1.0.2 2026-12-21: admin layout cleanup — instant log search on list and viewer, zenX dark-mode readable entries/cards; v1.0.1 2026-12-20: fix delete/settings/view/download links double-escaping (&amp;amp;) so actions never arrived; delete-all accepts DELETE in any case. v1.0.0 2026-12-20: initial release.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
