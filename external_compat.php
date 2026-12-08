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
 * Compatibility aliases for the Moodle External API before and after Moodle 4.2.
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;

if (class_exists(\core_external\external_api::class)) {
    class_alias(\core_external\external_api::class, __NAMESPACE__ . "\\external_api");
    class_alias(\core_external\external_value::class, __NAMESPACE__ . "\\external_value");
    class_alias(\core_external\external_single_structure::class, __NAMESPACE__ . "\\external_single_structure");
    class_alias(\core_external\external_function_parameters::class, __NAMESPACE__ . "\\external_function_parameters");
} else {
    require_once("{$CFG->libdir}/externallib.php");

    class_alias(\external_api::class, __NAMESPACE__ . "\\external_api");
    class_alias(\external_value::class, __NAMESPACE__ . "\\external_value");
    class_alias(\external_single_structure::class, __NAMESPACE__ . "\\external_single_structure");
    class_alias(\external_function_parameters::class, __NAMESPACE__ . "\\external_function_parameters");
}
