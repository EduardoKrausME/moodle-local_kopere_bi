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
 * Tests for IP geolocation response handling.
 *
 * @package   local_kopere_bi
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_bi;

/**
 * Tests for IP geolocation without live network requests.
 *
 * @covers \local_kopere_bi\ip_location
 * @covers \local_kopere_bi\feature
 * @covers \local_kopere_bi\task\ip_location_update
 */
final class ip_location_test extends \advanced_testcase {
    /**
     * GeoJS fields are mapped to the existing cache structure.
     */
    public function test_geojs_response_mapping(): void {
        $method = new \ReflectionMethod(ip_location::class, 'parse_location');
        $method->setAccessible(true);
        $response = json_encode([
            'ip' => '8.8.8.8',
            'country' => 'United States',
            'country_code' => 'US',
            'city' => 'Mountain View',
            'latitude' => '37.4056',
            'longitude' => '-122.0775',
        ]);
        $data = $method->invoke(null, $response, '8.8.8.8');
        $this->assertSame('US', $data->countryCode);
        $this->assertSame('United States', $data->country);
        $this->assertSame('Mountain View', $data->city);
        $this->assertSame('37.4056', $data->lat);
        $this->assertSame('-122.0775', $data->lon);
    }

    /**
     * Invalid responses and results for different IPs must be rejected.
     */
    public function test_invalid_geojs_response(): void {
        $method = new \ReflectionMethod(ip_location::class, 'parse_location');
        $method->setAccessible(true);
        $this->assertFalse($method->invoke(null, 'invalid json', '8.8.8.8'));
        $this->assertFalse($method->invoke(null, '{"ip":"1.1.1.1","country_code":"US"}', '8.8.8.8'));
        $this->assertFalse($method->invoke(null, '{"ip":"8.8.8.8"}', '8.8.8.8'));
    }

    /**
     * An unset or disabled setting blocks lookups even when a retry is forced.
     */
    public function test_geolocation_requires_explicit_opt_in(): void {
        global $DB;

        $this->resetAfterTest();
        unset_config("geolocation_enabled", "local_kopere_bi");
        $this->assertFalse(feature::geolocation_enabled());
        $this->assertFalse(ip_location::resolve("192.168.1.2", true));
        $this->assertFalse($DB->record_exists("local_kopere_bi_iplocation", ["ip" => "192.168.1.2"]));

        set_config("geolocation_enabled", 1, "local_kopere_bi");
        $this->assertTrue(feature::geolocation_enabled());
        $location = ip_location::resolve("192.168.1.2", true);
        $this->assertSame(ip_location::STATUS_UNRESOLVABLE, (int)$location->status);

        set_config("geolocation_enabled", 0, "local_kopere_bi");
        $this->assertFalse(feature::geolocation_enabled());
        $this->assertFalse(ip_location::resolve("192.168.1.3", true));
        $this->assertFalse(ip_location::resolve("192.168.1.2", true));
        $this->assertFalse($DB->record_exists("local_kopere_bi_iplocation", ["ip" => "192.168.1.3"]));
        $this->assertSame((int)$location->id, (int)ip_location::find("192.168.1.2")->id);
    }

    /**
     * The network boundary rejects lookups when geolocation is disabled.
     */
    public function test_external_request_is_blocked_by_default(): void {
        $this->resetAfterTest();
        unset_config("geolocation_enabled", "local_kopere_bi");
        $method = new \ReflectionMethod(ip_location::class, "request_location");
        $method->setAccessible(true);
        $this->assertFalse($method->invoke(null, "192.0.2.1"));
    }

    /**
     * Scheduled processing leaves missing and retryable locations untouched until opt-in.
     */
    public function test_cron_requires_explicit_opt_in(): void {
        global $DB;

        $this->resetAfterTest();
        unset_config("geolocation_enabled", "local_kopere_bi");
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $now = time();
        $onlineid = $DB->insert_record("local_kopere_bi_online", (object)[
            "userid" => $user->id,
            "courseid" => $course->id,
            "moduleid" => 0,
            "seconds" => 1,
            "currenttime" => $now,
            "lastip" => "192.168.1.2",
        ]);
        $retryid = $DB->insert_record("local_kopere_bi_iplocation", (object)[
            "ip" => "192.168.1.3",
            "status" => ip_location::STATUS_RETRY,
            "lastattempt" => 0,
            "timecreated" => $now,
            "timemodified" => $now,
        ]);
        $this->assertFalse(ip_location::resolve_online_record($onlineid, true));
        $task = new \local_kopere_bi\task\ip_location_update();
        $task->execute();
        $this->assertFalse($DB->record_exists("local_kopere_bi_iplocation", ["ip" => "192.168.1.2"]));
        $this->assertNull($DB->get_field("local_kopere_bi_online", "iplocationid", ["id" => $onlineid]));
        $retry = $DB->get_record("local_kopere_bi_iplocation", ["id" => $retryid], "*", MUST_EXIST);
        $this->assertSame(ip_location::STATUS_RETRY, (int)$retry->status);
        $this->assertSame(0, (int)$retry->lastattempt);

        set_config("geolocation_enabled", 1, "local_kopere_bi");
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
        $this->assertNotEmpty($DB->get_field("local_kopere_bi_online", "iplocationid", ["id" => $onlineid]));
        $this->assertEquals(ip_location::STATUS_UNRESOLVABLE,
            $DB->get_field("local_kopere_bi_iplocation", "status", ["id" => $retryid]));
    }

    /**
     * Private addresses are never sent to the provider.
     */
    public function test_private_ip_stays_unresolvable(): void {
        $this->resetAfterTest();
        set_config("geolocation_enabled", 1, "local_kopere_bi");
        $location = ip_location::resolve('192.168.1.2', true);
        $this->assertSame(ip_location::STATUS_UNRESOLVABLE, (int)$location->status);
    }

    /**
     * Resolved records are reused without contacting the provider.
     */
    public function test_resolved_ip_is_cached(): void {
        global $DB;
        $this->resetAfterTest();
        set_config("geolocation_enabled", 1, "local_kopere_bi");
        $now = time();
        $id = $DB->insert_record('local_kopere_bi_iplocation', (object)[
            'ip' => '8.8.8.8',
            'country_name' => 'United States',
            'country_code' => 'US',
            'status' => ip_location::STATUS_RESOLVED,
            'lastattempt' => $now,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $location = ip_location::resolve('8.8.8.8', true);
        $this->assertSame((int)$id, (int)$location->id);
        $this->assertSame('US', $location->country_code);
    }
}
