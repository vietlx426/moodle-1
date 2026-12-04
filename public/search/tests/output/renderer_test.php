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

namespace core_search\output;

use core_mocksearch\search\mock_search_area;

/**
 * Unit tests for the search renderer.
 *
 * @package     core_search
 * @category    test
 * @copyright   2026 The Open University
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(renderer::class, 'render_result')]
final class renderer_test extends \advanced_testcase {
    /** @var \core_search_generator Search generator. */
    protected $generator = null;

    /**
     * Loads the fixtures.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/search/tests/fixtures/testable_core_search.php');
        require_once($CFG->dirroot . '/search/tests/fixtures/mock_search_area.php');
    }

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enableglobalsearch', true);

        \testable_core_search::instance();
        $this->generator = self::getDataGenerator()->get_plugin_generator('core_search');
        $this->generator->setup();
    }

    public function tearDown(): void {
        // Moodle DML freaks out if we don't teardown the temp table after each run.
        if ($this->generator) {
            $this->generator->teardown();
            $this->generator = null;
        }
        parent::tearDown();
    }

    /**
     * Data provider for {@see test_render_result_text_length}.
     *
     * @return array
     */
    public static function render_result_text_length_provider(): array {
        return [
            'default length' => [null],
            'shorter than the text' => [100],
            'longer than the text' => [2000],
        ];
    }

    /**
     * Text fields are shortened to the result text length setting, and the title to SEARCH_RESULT_STRING_SIZE.
     *
     * @param int|null $length Result text length setting, null to leave the default
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_result_text_length_provider')]
    public function test_render_result_text_length(?int $length): void {
        global $PAGE;

        $this->setAdminUser();
        if ($length !== null) {
            set_config('searchresulttextlength', $length);
        }
        $textsize = \core_search\manager::get_result_text_length();

        $fields = ['content', 'description1', 'description2'];
        $data = new \stdClass();
        $data->title = 'Title ' . str_repeat('word ', 50) . 'titleend';
        foreach ($fields as $field) {
            $data->$field = "$field " . str_repeat('word ', 300) . "{$field}end";
        }
        $record = $this->generator->create_record($data);
        $area = new mock_search_area();
        $doc = (new \mock_search\engine())->to_document($area, $area->convert_record_to_doc_array($record));

        $html = $PAGE->get_renderer('core_search')->render_result($doc);

        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8">' . $html, LIBXML_NOERROR);
        $xpath = new \DOMXPath($dom);

        $title = trim($xpath->query('//h4[@class="result-title"]/a')->item(0)->textContent);
        $this->assertLessThanOrEqual(renderer::SEARCH_RESULT_STRING_SIZE, \core_text::strlen($title));
        $this->assertStringEndsWith('...', $title);

        $texts = $xpath->query('//div[@class="result-content"]');
        $this->assertCount(count($fields), $texts);
        foreach ($fields as $i => $field) {
            $text = trim($texts->item($i)->textContent);
            if (\core_text::strlen($data->$field) <= $textsize) {
                $this->assertSame($data->$field, $text);
            } else {
                $this->assertLessThanOrEqual($textsize, \core_text::strlen($text));
                $this->assertStringStartsWith("$field word", $text);
                $this->assertStringEndsWith('...', $text);
            }
        }
    }
}
