<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// zenX Display Logs creates no database tables; it reads the logs folder.
// This file only registers the admin filename constant.
if (!defined('FILENAME_ZENX_DISPLAY_LOGS')) define('FILENAME_ZENX_DISPLAY_LOGS', 'zenx_display_logs');
