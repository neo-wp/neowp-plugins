<?php
namespace NeoAnimate\NeoGlobal; if (!defined("ABSPATH")) { die("neoWP direct access not allowed"); }

// Carefully implemented activation, deactivation and uninstall hooks with late cache cleanup and selective deletion of neo_ options.
// Plugin activation
register_activation_hook(\NeoAnimate\NeoGlobal\plugin_entry_file_path(), function () {
    \NeoAnimate\NeoGlobal\global_log_with_module_name("_global-activate-deactivate-uninstall", "Activate plugin " . \NeoAnimate\NeoGlobal\plugin_slug() . "-" . \NeoAnimate\NeoGlobal\plugin_edition());
    \NeoAnimate\NeoGlobal\call_interface_func_implemented('\NeoAnimate\NeoFreemius\interface_freemius_activate_hook_20260210')(\NeoAnimate\NeoGlobal\plugin_slug(), \NeoAnimate\NeoGlobal\plugin_edition(), \NeoAnimate\NeoGlobal\plugin_version());
});

// Plugin deactivation
register_deactivation_hook(\NeoAnimate\NeoGlobal\plugin_entry_file_path(), function () {
    \NeoAnimate\NeoGlobal\call_interface_func_implemented('\NeoAnimate\NeoFreemius\interface_freemius_deactivate_hook_20260210')(\NeoAnimate\NeoGlobal\plugin_slug(), \NeoAnimate\NeoGlobal\plugin_edition(), \NeoAnimate\NeoGlobal\plugin_version());
    \NeoAnimate\NeoGlobal\add_action_hook("shutdown:max", function() {
        \NeoAnimate\NeoGlobal\global_log_with_module_name("_global-activate-deactivate-uninstall", "Deactivate plugin " . \NeoAnimate\NeoGlobal\plugin_slug() . "-" . \NeoAnimate\NeoGlobal\plugin_edition());
        clear_plugin_cache(delete_all: false);
        \NeoAnimate\NeoGlobal\flush_all_third_party_caches();
    });
});

// Plugin update
\NeoAnimate\NeoGlobal\add_filter_hook("upgrader_post_install", function ($response, $hook_extra, $result) {
    if (!is_array($result) || !isset($result["destination_name"])) { return $response; }
    if (!($result["destination_name"] === \NeoAnimate\NeoGlobal\get_bundle_slug(\NeoAnimate\NeoGlobal\plugin_slug(), \NeoAnimate\NeoGlobal\plugin_edition()))) { return $response; }
    \NeoAnimate\NeoGlobal\global_log_with_module_name("_global-activate-deactivate-uninstall", "Clear cache because of plugin update " . \NeoAnimate\NeoGlobal\plugin_slug() . "-" . \NeoAnimate\NeoGlobal\plugin_edition());
    clear_plugin_cache(delete_all: false);
    \NeoAnimate\NeoGlobal\flush_all_third_party_caches();
    return $response;
});

// Plugin uninstall
function uninstall() {
    \NeoAnimate\NeoGlobal\call_interface_func_implemented('\NeoAnimate\NeoFreemius\interface_freemius_uninstall_hook_20260210')(\NeoAnimate\NeoGlobal\plugin_slug(), \NeoAnimate\NeoGlobal\plugin_edition(), \NeoAnimate\NeoGlobal\plugin_version());
    \NeoAnimate\NeoGlobal\add_action_hook("shutdown:max", function() {
        \NeoAnimate\NeoGlobal\global_log_with_module_name("_global-activate-deactivate-uninstall", "Uninstall plugin " . \NeoAnimate\NeoGlobal\plugin_slug() . "-" . \NeoAnimate\NeoGlobal\plugin_edition());

        clear_plugin_cache(delete_all: true);
        if (\NeoAnimate\NeoGlobal\fs_file_exists(WP_CONTENT_DIR . "/cache/neo-log.txt")) { \NeoAnimate\NeoGlobal\fs_unlink(WP_CONTENT_DIR . "/cache/neo-log.txt"); } /* Usage of WP_CONTENT_DIR is OK here because there is no better alternative for the wp-content/cache folder #suppressLinterWporgDirectoryConstantCheck */
        \NeoAnimate\NeoGlobal\flush_all_third_party_caches();

        foreach (array_keys(get_plugins()) as $plugin_file) {
            if (dirname(\NeoAnimate\NeoGlobal\wp_plugin_dir() . "/" . $plugin_file) === \NeoAnimate\NeoGlobal\plugin_path_no_symlink_follow()) { continue; }
            if (!str_starts_with($plugin_file, "neo-")) { continue; }
            return;
        }

        \NeoAnimate\NeoGlobal\delete_all_neo_options();
    });
}

if (!did_action("pre_uninstall_plugin")) {
    register_uninstall_hook(\NeoAnimate\NeoGlobal\plugin_entry_file_path(), "\\" . __NAMESPACE__ . "\\" . "uninstall");
}

// Clean up plugin cache folder
function clear_plugin_cache($delete_all = false, $force = false) {
    \NeoAnimate\NeoGlobal\global_log_with_module_name("_global-activate-deactivate-uninstall", "Clear plugin cache " . \NeoAnimate\NeoGlobal\plugin_slug() . "-" . \NeoAnimate\NeoGlobal\plugin_edition());

    $cache_path = \NeoAnimate\NeoGlobal\cache_path(only_get_path: true);
    if (count(\NeoAnimate\NeoGlobal\fs_glob("$cache_path/custom-*")) > 0 && !$force) { return; }
    \NeoAnimate\NeoGlobal\wait_until_no_synclock_locks_in_subdirs($cache_path, timeout: 5);

    $failed_delete_items = [];
    if ($delete_all) {
        $delete_success = \NeoAnimate\NeoGlobal\delete_all($cache_path);
        if (!$delete_success) { $failed_delete_items[]= $cache_path; }
    } else {
        $delete_cache_folder_with_exceptions = function () use (&$cache_path, &$failed_delete_items, $force) {
            $exceptions = [
                ".version",
                ".lock*",
                "neo-log--*",
                "neo-tool-passkey",
                "neo-gpt-engine",
                "cache-hash.json",
                "index.php",
                ...($force ? [] : ["neo-optimize"]),
            ];
            $items = \NeoAnimate\NeoGlobal\array_filter_better(array_merge(\NeoAnimate\NeoGlobal\fs_glob("$cache_path/*", GLOB_MARK), \NeoAnimate\NeoGlobal\fs_glob("$cache_path/.*", GLOB_MARK)), function ($item) use ($exceptions) { if (in_array(basename($item), [".", ".."])) { return; } foreach ($exceptions as $ex) { if (\NeoAnimate\NeoGlobal\fs_fnmatch($ex, basename($item))) return false; } return true; });
            foreach ($items as $item) { $delete_success = \NeoAnimate\NeoGlobal\delete_all($item); if (!$delete_success) { $failed_delete_items[]= $item; } }
        };

        $delete_cache_folder_with_exceptions();
    }
    if (!empty($failed_delete_items)) { \NeoAnimate\NeoGlobal\global_warn_with_module_name("_global-activate-deactivate-uninstall", "Could not delete cache folder(s) " . implode(", ", $failed_delete_items)); }

    if (did_action("neo_init")) {                               \NeoAnimate\NeoGlobal\call_interface_func_implemented('\NeoAnimate\NeoDraw\interface_draw_pagebuilder_elementor_inline_svg_db_clear_20251118')(); }
    else { \NeoAnimate\NeoGlobal\add_action_hook("neo_init", function () { \NeoAnimate\NeoGlobal\call_interface_func_implemented('\NeoAnimate\NeoDraw\interface_draw_pagebuilder_elementor_inline_svg_db_clear_20251118')(); }); }
}
