<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Display Logs installer (v1.0.0).
 * Creates Configuration > zenX Display Logs settings and the
 * Tools > zenX Display Logs admin page. No tables are created and
 * no log files are touched. Uninstall deregisters the page and
 * removes the settings; log files are never deleted by uninstall.
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    private function installSettings(): void
    {
        $groupId = $this->addConfigurationGroup([
            'configuration_group_title' => 'zenX Display Logs',
            'configuration_group_description' => 'Admin log viewer for the store logs folder',
            'visible' => 1,
        ]);
        $bool = "zen_cfg_select_option(['true', 'false'], ";
        $settings = [
            'ZENX_DISPLAY_LOGS_ENABLED' => ['Display Logs Enabled', 'true', 'Master switch. When off, the log list and viewer are blocked (settings stay reachable so it can be turned back on).', $bool],
            'ZENX_DISPLAY_LOGS_LINES_PER_PAGE' => ['Entries Per Page', '200', 'Log entries shown per page in the viewer (10-1000).', null],
            'ZENX_DISPLAY_LOGS_REDACT_DEFAULT' => ['Redact Credentials By Default', 'true', 'Hide passwords, tokens and keys in displayed log content by default. Downloads are always redacted.', $bool],
            'ZENX_DISPLAY_LOGS_KEEP_DAYS' => ['Keep Logs (Days)', '30', 'Default age for "delete older than" housekeeping. Nothing is deleted automatically.', null],
            'ZENX_DISPLAY_LOGS_SHOW_ADMIN' => ['Show Admin Logs', 'true', 'List myDEBUG-adm-*.log (admin) files.', $bool],
            'ZENX_DISPLAY_LOGS_SHOW_CATALOG' => ['Show Catalog Logs', 'true', 'List myDEBUG-*.log (catalog/storefront) files.', $bool],
            'ZENX_DISPLAY_LOGS_SHOW_OTHER' => ['Show Other Logs', 'true', 'List other .log files in the logs folder.', $bool],
            'ZENX_DISPLAY_LOGS_REFRESH_SECONDS' => ['Auto-Refresh Seconds', '30', 'Interval used by the auto-refresh toggle on the list and viewer (5-300).', null],
        ];
        $sort = 1;
        foreach ($settings as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            $this->addConfigurationKey($key, $properties);
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('toolsZenxDisplayLogs')) {
                zen_register_admin_page('toolsZenxDisplayLogs', 'BOX_TOOLS_ZENX_DISPLAY_LOGS',
                    'FILENAME_ZENX_DISPLAY_LOGS', '', 'tools', 'Y', 22);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('toolsZenxDisplayLogs','BOX_TOOLS_ZENX_DISPLAY_LOGS','FILENAME_ZENX_DISPLAY_LOGS','','tools','Y',22)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'toolsZenxDisplayLogs')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'toolsZenxDisplayLogs')");
    }

    protected function executeInstall()
    {
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['toolsZenxDisplayLogs']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'toolsZenxDisplayLogs'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'toolsZenxDisplayLogs'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_DISPLAY_LOGS_%'");
        $db->Execute("DELETE FROM " . $groupTable . " WHERE configuration_group_title = 'zenX Display Logs'");
        // Log files are intentionally never touched by uninstall.
        parent::executeUninstall();
    }
}
