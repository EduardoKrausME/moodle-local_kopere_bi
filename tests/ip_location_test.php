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
 * Tests for the external geolocation configuration.
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi;

/**
 * Tests for opt-in IP lookups.
 *
 * @covers \local_kopere_bi\ip_location
 */
final class ip_location_test extends \advanced_testcase {
    /**
     * Unconfigured installations must not attempt an external lookup.
     */
    public function test_no_key_keeps_public_ip_pending(): void {
        $this->resetAfterTest();
        set_config('ipapi_pro_key', '', 'local_kopere_bi');
        $this->assertFalse(ip_location::external_lookup_enabled());
        $location = ip_location::resolve('8.8.8.8', true);
        $this->assertSame(ip_location::STATUS_PENDING, (int)$location->status);
        $this->assertSame(0, (int)$location->lastattempt);
    }

    /**
     * Configuring a key explicitly enables the provider.
     */
    public function test_key_enables_provider(): void {
        $this->resetAfterTest();
        set_config('ipapi_pro_key', 'test-key', 'local_kopere_bi');
        $this->assertTrue(ip_location::external_lookup_enabled());
    }

    /**
     * Private addresses are never sent to the provider.
     */
    public function test_private_ip_stays_unresolvable(): void {
        $this->resetAfterTest();
        set_config('ipapi_pro_key', 'test-key', 'local_kopere_bi');
        $location = ip_location::resolve('192.168.1.2', true);
        $this->assertSame(ip_location::STATUS_UNRESOLVABLE, (int)$location->status);
    }
}
