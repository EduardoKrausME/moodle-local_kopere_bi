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
 * Shared prerequisites for bundled report definitions.
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi;

/**
 * Select the compatible stock SQL without modifying institutional customisations.
 */
final class report_prerequisite {
    /**
     * Evaluate a database family or a restricted Moodle version SQL predicate.
     *
     * @param string|null $requirement Report prerequisite.
     * @param string|null $family Database family override for inventories.
     * @return bool
     */
    public static function supports(?string $requirement, ?string $family = null): bool {
        global $DB;

        $requirement = trim((string)$requirement);
        $name = strtolower($requirement);
        $aliases = ["pgsql" => "postgres", "postgresql" => "postgres", "mariadb" => "mysql"];
        $name = $aliases[$name] ?? $name;
        if (in_array($name, ["mysql", "postgres"], true)) {
            return $name === ($family ?? $DB->get_dbfamily());
        }
        if (preg_match("/^SELECT\\b/i", $requirement)) {
            return self::supports_version_sql($requirement);
        }
        // Preserve other prerequisite types and empty definitions.
        return true;
    }

    /**
     * Execute only the supported read-only version predicate, using a bound threshold.
     *
     * @param string $requirement SQL prerequisite.
     * @return bool
     */
    private static function supports_version_sql(string $requirement): bool {
        global $DB;

        $pattern = "~^SELECT COUNT\\(\\*\\) FROM \\{config\\} WHERE name = 'version' " .
            "AND CAST\\(value AS DECIMAL\\(20, 5\\)\\) >= ([0-9]{10})$~iD";
        if (!preg_match($pattern, $requirement, $matches)) {
            throw new \coding_exception("Unsupported report version SQL prerequisite.");
        }
        // CASE prevents conversion of unrelated, non-numeric configuration values.
        $sql = "SELECT COUNT(*) FROM {config} WHERE name = :name " .
            "AND CAST(CASE WHEN name = 'version' THEN value ELSE NULL END AS DECIMAL(20, 5)) >= :version";
        return (int)$DB->get_field_sql($sql, ["name" => "version", "version" => $matches[1]]) > 0;
    }

    /**
     * An element remains available when it provides a compatible fallback query.
     *
     * @param array $element Stock report element.
     * @param string|null $family Database family override.
     * @return bool
     */
    public static function supports_element(array $element, ?string $family = null): bool {
        $requirement = $element["pre_requisit"] ?? null;
        if (self::supports($requirement, $family)) {
            return true;
        }
        return preg_match("/^SELECT\\b/i", trim((string)$requirement)) &&
            !empty($element["commandsql_fallback"]);
    }

    /**
     * Resolve an exact bundled SCORM query for the installed Moodle schema.
     *
     * Keep the canonical query in storage so a subsequent Moodle core upgrade
     * automatically selects the modern SQL without rewriting stored reports.
     * Edited SQL is never replaced.
     *
     * @param string $sql Original report SQL.
     * @return string Compatible report SQL.
     */
    public static function resolve_stock_sql(string $sql): string {
        if (strpos($sql, "mdl_scorm_attempt") === false) {
            return $sql;
        }

        static $definitions = null;
        if ($definitions === null) {
            $definitions = [];
            foreach (["078", "078-postgres", "079"] as $suffix) {
                $path = dirname(__DIR__) . "/db/files/page-{$suffix}.json";
                $page = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
                $element = $page["blocks"][0]["elements"][0];
                $definitions[$element["commandsql"]] = $element;
            }
        }

        $element = $definitions[$sql] ?? null;
        if ($element !== null && !self::supports($element["pre_requisit"])) {
            return $element["commandsql_fallback"];
        }
        return $sql;
    }
}
