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
 * Tests for MySQL and PostgreSQL variants of bundled reports.
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi;

use advanced_testcase;
use local_kopere_bi\install\reports;

/**
 * Verify report variants are independent and imported only for their database family.
 *
 * @covers \local_kopere_bi\install\reports
 */
final class postgres_reports_test extends advanced_testcase {
    /**
     * Every MySQL-only page must have a PostgreSQL counterpart with unique identifiers.
     *
     * @return void
     */
    public function test_all_mysql_only_pages_have_postgres_variants(): void {
        $files = glob(__DIR__ . "/../db/files/page-*-postgres.json");
        $this->assertCount(40, $files);

        $allkeys = [];
        foreach ($files as $file) {
            $postgres = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $mysqlfile = str_replace("-postgres.json", ".json", $file);
            $this->assertFileExists($mysqlfile);
            $mysql = json_decode(file_get_contents($mysqlfile), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame("mysql", $mysql["pre_requisit"]);
            $this->assertSame("postgres", $postgres["pre_requisit"]);
            $this->assertNotSame($mysql["refkey"], $postgres["refkey"]);
            $this->assertSame($mysql["title"], $postgres["title"]);
            $this->assertCount(count($mysql["blocks"]), $postgres["blocks"]);

            foreach ($postgres["blocks"] as $blockindex => $block) {
                $sourceblock = $mysql["blocks"][$blockindex];
                $this->assertNotSame($sourceblock["refkey"], $block["refkey"]);
                $this->assertCount(count($sourceblock["elements"]), $block["elements"]);
                foreach ($block["elements"] as $index => $element) {
                    $this->assertNotSame($sourceblock["elements"][$index]["refkey"], $element["refkey"]);
                    $this->assertNotEmpty($element["commandsql"]);
                    $this->assertDoesNotMatchRegularExpression(
                        "/\b(?:UNIX_TIMESTAMP|FROM_UNIXTIME|GROUP_CONCAT|DATE_FORMAT|TIME_TO_SEC|" .
                        "DATEDIFF|WEEKDAY|DAYOFMONTH|PERIOD_DIFF|CURDATE)\s*\(/i",
                        $element["commandsql"]
                    );
                    $allkeys[] = $element["refkey"];
                }
                $allkeys[] = $block["refkey"];
            }
            $allkeys[] = $postgres["refkey"];
        }
        $this->assertCount(count(array_unique($allkeys)), $allkeys);
        foreach ($allkeys as $refkey) {
            $this->assertLessThanOrEqual(50, strlen($refkey));
        }
    }

    /**
     * Shared dashboards must preserve MySQL and PostgreSQL blocks independently.
     *
     * @return void
     */
    public function test_shared_dashboards_have_both_block_variants(): void {
        foreach ([1, 4, 8] as $number) {
            $path = __DIR__ . "/../db/files/page-" . sprintf("%03d", $number) . ".json";
            $page = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $mysql = [];
            $postgres = [];
            foreach ($page["blocks"] as $block) {
                if (($block["pre_requisit"] ?? "") === "mysql") {
                    $mysql[] = $block;
                } else if (($block["pre_requisit"] ?? "") === "postgres") {
                    $postgres[] = $block;
                }
            }
            $this->assertNotEmpty($mysql);
            $this->assertCount(count($mysql), $postgres);
            foreach ($postgres as $block) {
                $this->assertStringEndsWith("_pg", $block["refkey"]);
                foreach ($block["elements"] as $element) {
                    $this->assertSame("postgres", $element["pre_requisit"]);
                    $this->assertStringEndsWith("_pg", $element["refkey"]);
                }
            }
        }
    }

    /**
     * The installer must skip definitions for the other database family.
     *
     * @return void
     */
    public function test_import_selects_only_current_database_family(): void {
        global $DB;

        $this->resetAfterTest();
        foreach (["local_kopere_bi_element", "local_kopere_bi_block",
            "local_kopere_bi_page", "local_kopere_bi_cat"] as $table) {
            $DB->delete_records($table);
        }

        $path = __DIR__ . "/../db/files/";
        reports::from_file($path . "page-012.json");
        reports::from_file($path . "page-012-postgres.json");
        reports::from_file($path . "page-008.json");

        $mysqlpage = "kbi_page_inactive_users_in_system_inact";
        $postgrespage = $mysqlpage . "_pg";
        $ispostgres = $DB->get_dbfamily() === "postgres";

        $this->assertSame(!$ispostgres, $DB->record_exists(
            "local_kopere_bi_page", ["refkey" => $mysqlpage]
        ));
        $this->assertSame($ispostgres, $DB->record_exists(
            "local_kopere_bi_page", ["refkey" => $postgrespage]
        ));
        $this->assertSame(!$ispostgres, $DB->record_exists(
            "local_kopere_bi_block", ["refkey" => "dashboard-1"]
        ));
        $this->assertSame($ispostgres, $DB->record_exists(
            "local_kopere_bi_block", ["refkey" => "dashboard-1_pg"]
        ));
    }
    /**
     * Re-importing a bundled page must retain local SQL while filling missing elements.
     *
     * @return void
     */
    public function test_incremental_import_preserves_custom_sql_and_repairs_missing_elements(): void {
        global $DB;

        $this->resetAfterTest();
        foreach (["local_kopere_bi_element", "local_kopere_bi_block",
            "local_kopere_bi_page", "local_kopere_bi_cat"] as $table) {
            $DB->delete_records($table);
        }

        $path = __DIR__ . "/../db/files/page-008.json";
        reports::from_file($path);
        $suffix = $DB->get_dbfamily() === "postgres" ? "_pg" : "";
        $customkey = "report_dashboard_page_1_online" . $suffix;
        $missingkey = "report_dashboard_page_1_users" . $suffix;
        $custom = $DB->get_record("local_kopere_bi_element", ["refkey" => $customkey], "*", MUST_EXIST);
        $missing = $DB->get_record("local_kopere_bi_element", ["refkey" => $missingkey], "*", MUST_EXIST);

        $DB->set_field("local_kopere_bi_element", "commandsql", "SELECT 777 AS locally_customised",
            ["id" => $custom->id]);
        $DB->delete_records("local_kopere_bi_element", ["id" => $missing->id]);

        reports::from_file($path, true);
        $this->assertSame("SELECT 777 AS locally_customised",
            $DB->get_field("local_kopere_bi_element", "commandsql", ["id" => $custom->id]));
        $this->assertSame(1, $DB->count_records("local_kopere_bi_element", ["refkey" => $customkey]));
        $this->assertSame(1, $DB->count_records("local_kopere_bi_element", ["refkey" => $missingkey]));

        // An additional incremental import is idempotent and must not rewrite custom SQL.
        reports::from_file($path, true);
        $this->assertSame("SELECT 777 AS locally_customised",
            $DB->get_field("local_kopere_bi_element", "commandsql", ["id" => $custom->id]));
        $this->assertSame(1, $DB->count_records("local_kopere_bi_element", ["refkey" => $missingkey]));
    }


    /**
     * Supply an independent PHPUnit case for every PostgreSQL SQL definition.
     *
     * Independent cases prevent one PostgreSQL query error from aborting
     * subsequent checks in the same database transaction.
     *
     * @return array
     */
    public static function postgres_sql_cases(): array {
        $paths = glob(__DIR__ . "/../db/files/page-*-postgres.json");
        foreach ([1, 4, 8] as $number) {
            $paths[] = __DIR__ . "/../db/files/page-" . sprintf("%03d", $number) . ".json";
        }

        $cases = [];
        foreach ($paths as $path) {
            $page = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            foreach ($page["blocks"] as $block) {
                if (($block["pre_requisit"] ?? $page["pre_requisit"] ?? "") !== "postgres") {
                    continue;
                }
                foreach ($block["elements"] as $element) {
                    if (!in_array($element["pre_requisit"] ?? "", ["mysql", "mariadb"], true)) {
                        $cases[$element["refkey"]] = [$path, $element];
                    }
                }
            }
        }
        return $cases;
    }

    /**
     * Ensure PostgreSQL parses the SQL for this report with an empty result set.
     *
     * @dataProvider postgres_sql_cases
     * @covers \local_kopere_bi\block\util\sql_util::prepare_sql
     * @param string $path Source definition filename.
     * @param array $element PostgreSQL report definition.
     * @return void
     */
    public function test_postgres_variants_sql_is_executable(string $path, array $element): void {
        global $DB;

        if ($DB->get_dbfamily() !== "postgres") {
            $this->markTestSkipped("PostgreSQL-only query compatibility test.");
        }
        $this->resetAfterTest();
        if (!report_prerequisite::supports_element($element)) {
            // Verify the installer rejects the incompatible definition, rather than probing absent tables.
            reports::from_file($path);
            $this->assertFalse($DB->record_exists("local_kopere_bi_element", ["refkey" => $element["refkey"]]));
            return;
        }
        $prepared = \local_kopere_bi\block\util\sql_util::prepare_sql($element["commandsql"]);
        try {
            $recordset = $DB->get_recordset_sql(
                "SELECT * FROM (" . rtrim($prepared->sql, "; \n\r\t") .
                ") postgres_report_probe WHERE 1 = 0",
                $prepared->params
            );
            $recordset->close();
        } catch (\Throwable $exception) {
            $this->fail("PostgreSQL definition " . basename($path) . " failed: " . $exception->getMessage());
        }
        $this->assertTrue(true);
    }

}
