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

namespace local_kopere_bi\block\util;

use Exception;
use local_kopere_bi\filters\filter;
use local_kopere_bi\cohorts;
use local_kopere_bi\report_prerequisite;
use local_kopere_bi\vo\external_report;
use local_kopere_bi\vo\local_kopere_bi_element;
use local_kopere_dashboard\util\message;

/**
 * Class sql_util
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sql_util {

    /**
     * Function prepare_sql
     *
     * @param $sql
     * @return object
     * @throws Exception
     */
    public static function prepare_sql($sql) {
        global $CFG;

        $sql = report_prerequisite::resolve_stock_sql($sql);
        if (preg_match('/^\\\\\w+\\\\\w+/', $sql)) {
            /** @var external_report $class */
            $class = $sql;
            $parameters = $class::parameters();

            [$s, $params] = self::params($sql, $parameters->isfilteruser, $parameters->isfilterusercourse);

            return (object)["sql" => $sql, "params" => $params];
        } else {
            $isfilteruser = strpos($sql, ":userid") !== false;
            $isfiltercourse = strpos($sql, ":courseid") !== false;
            $isfiltercohort = (bool)preg_match("/:cohortid\\b/", $sql);

            [$sql, $params] = self::params($sql, $isfilteruser, $isfiltercourse, $isfiltercohort);

            if ($isfiltercohort) {
                $cohortid = (int)($params["cohortid"] ?? $params["count_1_cohortid"] ?? 0);
                if ($cohortid > 0 && !cohorts::can_view_cohort($cohortid)) {
                    throw new \moodle_exception("nopermissions", "error", "",
                        get_string("pluginname", "bifilters_cohort"));
                }
            }

            $sql = preg_replace('/\{([a-z][a-z0-9_]*)\}/', "{$CFG->prefix}$1", $sql);

            if ($CFG->prefix != "mdl_") {
                $sql = preg_replace('/mdl_(\w+)/', "{$CFG->prefix}\$1", $sql);
            }

            $sql = preg_replace('/UNIX_TIMESTAMP[\s+]?\([\s+]?\)/', time(), $sql);
            $sql = preg_replace('/AS[\s+]?\'(.*?)\'/', 'AS "$1"', $sql);

            return (object)["sql" => $sql, "params" => $params];
        }
    }

    /**
     * Function params
     *
     * @param $sql
     * @param bool $isfilteruser
     * @param bool $isfiltercourse
     * @param bool $isfiltercohort
     * @return array
     * @throws Exception
     */
    public static function params($sql, $isfilteruser = false, $isfiltercourse = false, $isfiltercohort = false) {
        global $USER, $COURSE;

        $params = [];
        if ($isfilteruser) {
            $userid = optional_param("userid", 0, PARAM_INT);
            if (!$userid) {
                if (isset($USER->filter_userid)) {
                    $userid = $USER->filter_userid;
                } else {
                    $userid = $USER->id;
                }
            }
            $USER->filter_userid = $userid;

            $count = mb_substr_count($sql, ":userid");
            $params["userid"] = $userid;
            if ($count == 1) {
                $params["userid"] = $userid;
            } else {
                $i = 0;
                $sql = preg_replace_callback(
                    '/:userid/',
                    function () use (&$i) {
                        $i++;
                        return ":count_{$i}_userid";
                    },
                    $sql,
                    -1, // Substituir todas as ocorrências.
                    $count // Contador de substituições.
                );

                for ($i = 1; $i <= $count; $i++) {
                    $params["count_{$i}_userid"] = $userid;
                }
            }
        }

        if ($isfiltercourse) {
            $courseid = optional_param("courseid", 0, PARAM_INT);
            if (!$courseid) {
                if (isset($USER->filter_courseid)) {
                    $courseid = $USER->filter_courseid;
                } else {
                    $courseid = $COURSE->id;
                }
            }
            $USER->filter_courseid = $courseid;

            $count = mb_substr_count($sql, ":courseid");
            $params["courseid"] = $courseid;
            if ($count == 1) {
                $params["courseid"] = $courseid;
            } else {
                $i = 0;
                $sql = preg_replace_callback(
                    '/:courseid/',
                    function () use (&$i) {
                        $i++;
                        return ":count_{$i}_courseid";
                    },
                    $sql,
                    -1, // Substituir todas as ocorrências.
                    $count // Contador de substituições.
                );

                for ($i = 1; $i <= $count; $i++) {
                    $params["count_{$i}_courseid"] = $courseid;
                }
            }
        }

        if ($isfiltercohort) {
            // Keep the most recently selected cohort, unless explicitly overridden in the URL.
            $selectedcohort = optional_param("cohortid", null, PARAM_INT);
            $cohortid = $selectedcohort === null ? (int)($USER->filter_cohortid ?? 0) : (int)$selectedcohort;
            $cohortid = max(0, $cohortid);
            $USER->filter_cohortid = $cohortid;

            // Moodle SQL parameters cannot use the same named placeholder more than once.
            $count = preg_match_all("/:cohortid\\b/", $sql);
            if ($count === 1) {
                $params["cohortid"] = $cohortid;
            } else if ($count > 1) {
                $index = 0;
                $sql = preg_replace_callback(
                    "/:cohortid\\b/",
                    function () use (&$index) {
                        $index++;
                        return ":count_{$index}_cohortid";
                    },
                    $sql
                );
                for ($index = 1; $index <= $count; $index++) {
                    $params["count_{$index}_cohortid"] = $cohortid;
                }
            }
        }

        // Allow installed filters to bind their own SQL placeholders.
        if (strpos($sql, ":") !== false) {
            foreach (\local_kopere_bi\plugininfo\bifilters::get_enabled_plugins() as $name => $path) {
                require_once("{$path}/classes/provider.php");
                $provider = "\\bifilters_{$name}\\provider";
                if (method_exists($provider, "bind_sql")) {
                    $provider::bind_sql($sql, $params);
                }
            }
        }

        return [$sql, $params];
    }

    /**
     * Function replace_keys_message
     *
     * @param local_kopere_bi_element $koperebielement
     * @return string
     * @throws Exception
     */
    public static function replace_keys_message($koperebielement) {
        global $CFG;

        $extra = "";
        if ($CFG->prefix != "mdl_") {
            $extra = get_string("sql_replace_keys_mdl", "local_kopere_bi", $CFG->prefix);
        }

        if ($koperebielement->type == "table") {
            $a = [
                "wwwroot" => $CFG->wwwroot,
                "replace_keys" => filter::get_replace_keys(),
                "subplugintype_bifilters_title" => get_string("subplugintype_bifilters_title", "local_kopere_bi"),
            ];
            return
                message::info(get_string("sql_replace_keys2_table", "local_kopere_bi", $a) . $extra) .
                message::warning(get_string("sql_read_only", "local_kopere_bi"));
        } else {
            return
                message::info(get_string("sql_replace_keys2_others", "local_kopere_bi", filter::get_replace_keys()) . $extra) .
                message::warning(get_string("sql_read_only", "local_kopere_bi"));
        }
    }
}
