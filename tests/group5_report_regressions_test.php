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
 * Regression tests for stock reports and bundled SQL.
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi;

use advanced_testcase;
use local_kopere_bi\block\util\sql_util;
use local_kopere_bi\install\reports;

/**
 * Active-driver SQL probes and regression checks for fixed metrics.
 * @package local_kopere_bi
 * @covers \local_kopere_bi\block\util\sql_util::prepare_sql
 * @covers \local_kopere_bi\report_prerequisite
 */
final class group5_report_regressions_test extends advanced_testcase {
    /**
     * Provide one independent SQL check per report.
     *
     * @return array<string, array{int}>
     */
    public static function report_ids(): array {
        $cases = [];
        foreach ([35, 37, 52, 53, 62, 63, 74, 75, 76, 77, 78, 79, 83, 87, 97, 120] as $id) {
            $cases["report_{$id}"] = [$id];
        }
        return $cases;
    }

    /**
     * Validate each SQL against the active Moodle database without loading rows.
     *
     * @dataProvider report_ids
     * @param int $number The report number.
     */
    public function test_report_sql_parses(int $number): void {
        global $DB;
        $this->resetAfterTest();
        $root = __DIR__ . "/../db/files/page-" . sprintf("%03d", $number);
        $suffix = $DB->get_dbfamily() === "postgres" &&
            file_exists($root . "-postgres.json") ? "-postgres" : "";
        $page = json_decode(file_get_contents($root . $suffix . ".json"),
            true, 512, JSON_THROW_ON_ERROR);
        $element = $page["blocks"][0]["elements"][0];
        $this->assertNotEmpty($page["refkey"]);
        $this->assertNotEmpty($element["refkey"]);
        if (in_array($number, [62, 77], true)) {
            $table = $number === 62 ? "question_references" : "scorm_attempt";
            $supported = $DB->get_manager()->table_exists($table);
            $this->assertSame($supported, report_prerequisite::supports_element($element));
            reports::from_file($root . $suffix . ".json");
            $this->assertSame($supported, $DB->record_exists("local_kopere_bi_page", ["refkey" => $page["refkey"]]));
            $this->assertSame($supported, $DB->record_exists("local_kopere_bi_element", ["refkey" => $element["refkey"]]));
            if (!$supported) {
                return;
            }
        }
        $this->assertTrue(report_prerequisite::supports_element($element));
        if (in_array($number, [78, 79], true)) {
            $modern = $DB->get_manager()->table_exists("scorm_attempt");
            $this->assertSame($modern, report_prerequisite::supports($element["pre_requisit"]));
            $selected = report_prerequisite::resolve_stock_sql($element["commandsql"]);
            $this->assertSame($modern ? $element["commandsql"] : $element["commandsql_fallback"], $selected);
            $customsql = $element["commandsql"] . " ";
            $this->assertSame($customsql, report_prerequisite::resolve_stock_sql($customsql));
        }
        $prepared = sql_util::prepare_sql($element["commandsql"]);
        $records = $DB->get_recordset_sql(
            "SELECT * FROM (" . rtrim($prepared->sql, "; \n\r\t") .
            ") group5_empty_probe WHERE 1 = 0", $prepared->params);
        $records->close();
    }

    /**
     * Version prerequisites must be read-only and fallbacks must not bypass database restrictions.
     */
    public function test_version_prerequisite(): void {
        $prefix = "SELECT COUNT(*) FROM {config} WHERE name = 'version' AND CAST(value AS DECIMAL(20, 5)) >= ";
        $this->assertTrue(report_prerequisite::supports($prefix . "2021041900"));
        $this->assertFalse(report_prerequisite::supports($prefix . "2999010100"));
        $this->assertFalse(report_prerequisite::supports_element(["pre_requisit" => $prefix . "2999010100"]));
        $this->assertTrue(report_prerequisite::supports_element([
            "pre_requisit" => $prefix . "2999010100", "commandsql_fallback" => "SELECT 1",
        ]));
        $this->assertFalse(report_prerequisite::supports_element([
            "pre_requisit" => "postgres", "commandsql_fallback" => "SELECT 1",
        ], "mysql"));
        $this->expectException(\coding_exception::class);
        report_prerequisite::supports("SELECT 1");
    }

    /**
     * Install the stock report on either schema without rewriting its stored SQL.
     */
    public function test_scorm_report_import_preserves_canonical_sql(): void {
        global $DB;
        $this->resetAfterTest();
        $path = __DIR__ . "/../db/files/page-079.json";
        $page = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $element = $page["blocks"][0]["elements"][0];
        reports::from_file($path);
        $stored = $DB->get_field("local_kopere_bi_element", "commandsql", ["refkey" => $element["refkey"]], MUST_EXIST);
        $this->assertSame($element["commandsql"], $stored);
        $this->assertSame(report_prerequisite::resolve_stock_sql($element["commandsql"]),
            report_prerequisite::resolve_stock_sql($stored));
    }

    /**
     * Ensure the exact reported defects cannot silently regress.
     */
    public function test_fixed_definitions(): void {
        foreach (["074", "074-postgres"] as $suffix) {
            $page = json_decode(file_get_contents(__DIR__ . "/../db/files/page-{$suffix}.json"),
                true, 512, JSON_THROW_ON_ERROR);
            $sql = $page["blocks"][0]["elements"][0]["commandsql"];
            $this->assertStringContainsString("AS contributors", $sql);
            if ($suffix === "074-postgres") {
                $this->assertStringContainsString("COUNT(DISTINCT fp.userid)", $sql);
                $this->assertStringNotContainsString("kbi_fp.userid", $sql);
            } else {
                $this->assertStringNotContainsString("GROUP BY a.id", $sql);
            }
        }
        $forum = json_decode(file_get_contents(__DIR__ . "/../db/files/page-076.json"),
            true, 512, JSON_THROW_ON_ERROR)["blocks"][0]["elements"][0];
        $this->assertArrayHasKey("replies_received", $forum["info"]["column"]);
        $this->assertStringContainsString("id={{{userid}}}",
            $forum["info"]["column"]["firstname"]["mustache"]);
        $quiz = json_decode(file_get_contents(__DIR__ . "/../db/files/page-120.json"),
            true, 512, JSON_THROW_ON_ERROR)["blocks"][0]["elements"][0]["commandsql"];
        $this->assertStringContainsString("MIN(qnext.id)", $quiz);
        $this->assertStringContainsString("a1.preview = 0 AND a2.preview = 0", $quiz);
        foreach (["075", "075-postgres"] as $suffix) {
            $page = json_decode(file_get_contents(__DIR__ . "/../db/files/page-{$suffix}.json"),
                true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame("string", $page["blocks"][0]["elements"][0]["info"]["column"]["id"]["type"]);
        }
    }
}
