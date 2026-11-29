<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * setting kopere file
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

global $removetitle;
if (!$removetitle) {
    $settings->add(
        new admin_setting_heading("kopere_bi_title", get_string("pluginname", "local_kopere_bi"), "")
    );
}

$options = [
    "default" => get_string("theme_palette_default", "local_kopere_bi"),
    "palette1" => get_string("theme_palette_palette", "local_kopere_bi", "1"),
    "palette2" => get_string("theme_palette_palette", "local_kopere_bi", "2"),
    "palette3" => get_string("theme_palette_palette", "local_kopere_bi", "3"),
    "palette4" => get_string("theme_palette_palette", "local_kopere_bi", "4"),
    "palette5" => get_string("theme_palette_palette", "local_kopere_bi", "5"),
    "palette6" => get_string("theme_palette_palette", "local_kopere_bi", "6"),
    "palette7" => get_string("theme_palette_palette", "local_kopere_bi", "7"),
    "palette8" => get_string("theme_palette_palette", "local_kopere_bi", "8"),
    "palette9" => get_string("theme_palette_palette", "local_kopere_bi", "9"),
    "palette10" => get_string("theme_palette_palette", "local_kopere_bi", "10"),
];
$name = 'local_kopere_bi/theme_palette';
$title = get_string("theme_palette_title", "local_kopere_bi");
$description =
    "<div id='id_s_local_kopere_bi_theme_palette_html'>" . get_string("theme_palette_desc", "local_kopere_bi") . " </div>" .
    "<a target='_blank' href='https://apexcharts.com/docs/options/theme/#palette'>" .
    get_string("theme_palette_desc2", "local_kopere_bi") . "</a>";
$setting = new admin_setting_configselect($name, $title, $description, "default", $options);
$settings->add($setting);

// JS from the theme_palette field.
$PAGE->requires->js_call_amd("local_kopere_bi/setting", "theme_palette");

$name = 'local_kopere_bi/chart_pie_default';
$title = get_string("chart_pie_default", "local_kopere_bi");
$setting = new admin_setting_configtextarea($name, $title, get_string("chart_default_desc", "local_kopere_bi"), "");
$settings->add($setting);

$name = 'local_kopere_bi/chart_column_default';
$title = get_string("chart_column_default", "local_kopere_bi");
$setting = new admin_setting_configtextarea($name, $title, get_string("chart_default_desc", "local_kopere_bi"), "");
$settings->add($setting);

$name = 'local_kopere_bi/chart_area_default';
$title = get_string("chart_area_default", "local_kopere_bi");
$setting = new admin_setting_configtextarea($name, $title, get_string("chart_default_desc", "local_kopere_bi"), "");
$settings->add($setting);

$name = 'local_kopere_bi/chart_line_default';
$title = get_string("chart_line_default", "local_kopere_bi");
$setting = new admin_setting_configtextarea($name, $title, get_string("chart_default_desc", "local_kopere_bi"), "");
$settings->add($setting);

// Runtime features and scheduled task execution.
$settings->add(new admin_setting_heading(
    "local_kopere_bi/feature_settings_heading",
    get_string("feature_settings_heading", "local_kopere_bi"),
    get_string("feature_settings_description", "local_kopere_bi")
));

$settings->add(new admin_setting_configcheckbox(
    "local_kopere_bi/online_tracking_enabled",
    get_string("online_tracking_enabled_title", "local_kopere_bi"),
    get_string("online_tracking_enabled_description", "local_kopere_bi"),
    1
));

$settings->add(new admin_setting_configcheckbox(
    "local_kopere_bi/report_tables_sync_enabled",
    get_string("report_tables_sync_enabled_title", "local_kopere_bi"),
    get_string("report_tables_sync_enabled_description", "local_kopere_bi"),
    1
));

$settings->add(new admin_setting_configcheckbox(
    "local_kopere_bi/analytics_snapshot_enabled",
    get_string("analytics_snapshot_enabled_title", "local_kopere_bi"),
    get_string("analytics_snapshot_enabled_description", "local_kopere_bi"),
    1
));

// External IP geolocation is opt-in through the paid HTTPS API key.
$settings->add(new admin_setting_configpasswordunmask(
    "local_kopere_bi/ipapi_pro_key",
    get_string("ipapi_pro_key_title", "local_kopere_bi"),
    get_string("ipapi_pro_key_description", "local_kopere_bi"),
    ""
));

$settings->add(new admin_setting_configcheckbox(
    "local_kopere_bi/ipapi_insecure_tls",
    get_string("ipapi_insecure_tls_title", "local_kopere_bi"),
    get_string("ipapi_insecure_tls_description", "local_kopere_bi"),
    0
));

// Learning analytics and risk thresholds.
$settings->add(new admin_setting_heading(
    "local_kopere_bi/analytics_heading",
    get_string("analytics_settings_heading", "local_kopere_bi"),
    get_string("analytics_settings_description", "local_kopere_bi")
));

$analyticssettings = [
    "analytics_medium_days" => 14,
    "analytics_high_days" => 30,
    "analytics_min_actions" => 5,
    "analytics_low_progress" => 25,
    "analytics_grace_days" => 7,
    "analytics_history_days" => 90,
];

foreach ($analyticssettings as $settingname => $defaultvalue) {
    $settings->add(new admin_setting_configtext(
        "local_kopere_bi/{$settingname}",
        get_string("{$settingname}_title", "local_kopere_bi"),
        get_string("{$settingname}_description", "local_kopere_bi"),
        $defaultvalue,
        PARAM_INT
    ));
}

// JS of the fields chart_XXX_default.
$PAGE->requires->js_call_amd("local_kopere_bi/setting", "chart_default");
