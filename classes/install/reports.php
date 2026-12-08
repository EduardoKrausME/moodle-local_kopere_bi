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
 * reports file
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi\install;

use Exception;
use local_kopere_bi\page_access;
use local_kopere_bi\report_prerequisite;
use local_kopere_bi\vo\local_kopere_bi_block;
use local_kopere_bi\vo\local_kopere_bi_cat;
use local_kopere_bi\vo\local_kopere_bi_element;

/**
 * Class reports
 *
 * @package local_kopere_bi
 */
class reports {
    /**
     * Function from_file
     *
     * @param string $pagefile
     * @param bool $preserveexisting Keep previously installed reports and customisations unchanged.
     * @throws Exception
     */
    public static function from_file($pagefile, bool $preserveexisting = false) {
        $jsonpage = file_get_contents($pagefile);

        $page = json_decode($jsonpage);
        if (!isset($page->title)) {
            return;
        }
        self::from_json($page, $preserveexisting);
    }

    /**
     * from_json
     *
     * @param object $page
     * @param bool $preserveexisting Keep existing definitions intact while adding missing reports.
     * @return void
     * @throws Exception
     */
    public static function from_json($page, bool $preserveexisting = false) {
        global $DB;

        $koperebipage = clone $page;
        unset($koperebipage->blocks);
        if (isset($koperebipage->capability)) {
            $koperebipage->capability = page_access::validate_capability((string)$koperebipage->capability);
        }

        if (!report_prerequisite::supports($koperebipage->pre_requisit ?? null)) {
            return;
        }

        // A page containing only SQL for another database must not be installed empty.
        $compatible = false;
        foreach ($page->blocks ?? [] as $block) {
            if (!report_prerequisite::supports($block->pre_requisit ?? null)) {
                continue;
            }
            foreach ($block->elements ?? [] as $element) {
                if (report_prerequisite::supports_element((array)$element)) {
                    $compatible = true;
                    break 2;
                }
            }
        }
        if (!$compatible) {
            return;
        }

        /** @var local_kopere_bi_cat $category */
        $category = $page->category;
        $category->id = self::save_record_by_refkey("local_kopere_bi_cat", $category, $preserveexisting);

        $koperebipage->time = time();
        $koperebipage->cat_id = $category->id;
        $page->id = self::save_record_by_refkey("local_kopere_bi_page", $koperebipage, $preserveexisting);

        foreach ($page->blocks as $block) {
            /** @var local_kopere_bi_block $koperebiblock */
            $koperebiblock = clone $block;
            unset($koperebiblock->elements);

            if (!report_prerequisite::supports($koperebiblock->pre_requisit ?? null)) {
                continue;
            }

            // Do not create empty blocks when all their elements target another engine.
            $elements = array_filter($block->elements ?? [], static function($element) {
                return report_prerequisite::supports_element((array)$element);
            });
            if (!$elements) {
                continue;
            }

            $koperebiblock->page_id = $page->id;
            $koperebiblock->time = time();
            $block->id = self::save_record_by_refkey("local_kopere_bi_block", $koperebiblock, $preserveexisting);

            foreach ($elements as $element) {
                /** @var local_kopere_bi_element $koperebielement */
                $koperebielement = clone $element;

                if (!report_prerequisite::supports_element((array)$koperebielement)) {
                    continue;
                }

                // Fallback SQL is bundled metadata, not a database column.
                unset($koperebielement->commandsql_fallback);
                if (!is_string($koperebielement->info)) {
                    $koperebielement->info = json_encode($koperebielement->info);
                }
                $koperebielement->block_id = $block->id;
                $koperebielement->time = time();
                $element->id = self::save_record_by_refkey("local_kopere_bi_element", $koperebielement, $preserveexisting);
            }
        }
    }

    /**
     * Inserts a record or updates it when the same refkey already exists.
     *
     * @param string $table
     * @param object $record
     * @param bool $preserveexisting When true, never overwrite or remove an existing definition.
     * @return int
     */
    private static function save_record_by_refkey($table, $record, bool $preserveexisting = false) {
        global $DB;

        if (!empty($record->refkey)) {
            $conditions = ["refkey" => $record->refkey];
            $itens = $DB->get_records($table, $conditions);
            if ($itens) {
                if (count($itens) == 1 || $preserveexisting) {
                    $record->id = reset($itens)->id;
                    if (!$preserveexisting && $table != "local_kopere_bi_cat") {
                        $DB->update_record($table, $record);
                    }
                    return $record->id;
                } else if (count($itens) > 1) {
                    $DB->delete_records($table, $conditions);
                }
            }
        }

        return $DB->insert_record($table, $record);
    }

}
