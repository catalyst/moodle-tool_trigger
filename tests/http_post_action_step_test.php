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

namespace tool_trigger;

/**
 * Test of the HTTP POST action step.
 *
 * @package    tool_trigger
 * @author     Aaron Wells <aaronw@catalyst.net.nz>
 * @copyright  Catalyst IT 2018
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_trigger\steps\actions\http_post_action_step
 */
final class http_post_action_step_test extends \advanced_testcase {
    /**
     * Test user.
     * @var \stdClass
     */
    protected $user;

    /**
     * A list of sent requests.
     * @var array
     */
    protected $requestssent;

    /**
     * Test event.
     * @var \core\event\user_profile_viewed
     */
    protected $event;

    /**
     * Set up the test environment.
     */
    public function setup(): void {
        $this->resetAfterTest(true);

        $this->requestssent = [];
        $this->user = \core_user::get_user_by_username('admin');
        $this->event = \core\event\user_profile_viewed::create([
            'objectid' => $this->user->id,
            'relateduserid' => $this->user->id,
            'context' => \context_user::instance($this->user->id),
            'other' => [
                'courseid' => 1,
                'courseshortname' => 'short name',
                'coursefullname' => 'full name',
            ],
        ]);

        // Run as the cron user  .
        \core\cron::setup_user();
    }

    /**
     * Build a mock HTTP handler returning the given response.
     *
     * @param \Psr\Http\Message\ResponseInterface $response Response returned by the mock handler.
     * @return \GuzzleHttp\HandlerStack Mock handler stack.
     */
    private function make_mock_http_handler($response) {

        $stack = \GuzzleHttp\HandlerStack::create(
            new \GuzzleHttp\Handler\MockHandler([$response])
        );
        $stack->push(
            \GuzzleHttp\Middleware::history($this->requestssent)
        );

        return $stack;
    }

    /**
     * Test supported HTTP methods.
     */
    public function test_supported_http_methods(): void {
        $expected = [
            'POST' => 'POST',
            'GET' => 'GET',
            'PUT' => 'PUT',
            'DELETE' => 'DELETE',
            'PATCH' => 'PATCH',
        ];
        $this->assertSame($expected, \tool_trigger\steps\actions\http_post_action_step::SUPPORTED_HTTP_METHODS);
    }

    /**
     * Test that POST method is set as default if no httpmethod set for the step class.
     * This is to make sure that steps created before httpmethod was introduced will  get it by default.
     */
    public function test_if_httpmethod_is_not_set_post_method_set_as_default(): void {
        $stepsettings = [
            'url' => 'http://http_post_action_step.example.com',
            'httpheaders' => 'My-Special-Header: {headervalue}',
            'httpparams' => '',
            'jsonencode' => '0',
        ];

        $step = new \tool_trigger\steps\actions\http_post_action_step(json_encode($stepsettings));

        $reflector = new \ReflectionClass(\tool_trigger\steps\actions\http_post_action_step::class);
        $property = $reflector->getProperty('httpmethod');
        $property->setAccessible(true);

        $this->assertEquals('POST', $property->getValue($step));
    }

    /**
     * Data provider for all supported HTTP methods.
     * @return array[]
     */
    public static function http_methods_data_provider(): array {
        return [
            ['POST'],
            ['GET'],
            ['PUT'],
            ['DELETE'],
            ['PATCH'],
        ];
    }

    /**
     * Simple test, with a successful response
     *
     * @dataProvider http_methods_data_provider
     * @param string $httpmethod
     */
    public function test_execute_200(string $httpmethod): void {
        $stepsettings = [
            'url' => 'http://http_post_action_step.example.com',
            'httpmethod' => $httpmethod,
            'httpheaders' => 'My-Special-Header: {headervalue}',
            'httpparams' => '',
            'jsonencode' => '0',
        ];
        $step = new \tool_trigger\steps\actions\http_post_action_step(json_encode($stepsettings));

        $response = new \GuzzleHttp\Psr7\Response(200, [], 'OK', 1.1, 'All good');
        $step->set_http_client_handler($this->make_mock_http_handler($response));

        [$status, $stepresults] = $step->execute(null, null, $this->event, []);

        $this->assertTrue($status);
        $this->assertEquals(1, count($this->requestssent));
        $this->assertEquals(200, $stepresults['http_response_status_code']);
        $this->assertEquals('All good', $stepresults['http_response_status_message']);
        $this->assertEquals('OK', $stepresults['http_response_body']);
    }

    /**
     * Test that we properly handle a 404 response. Guzzle will throw an exception in this
     * case, but the action step should catch the exception and handle it.
     *
     * @dataProvider http_methods_data_provider
     * @param string $httpmethod
     */
    public function test_execute_404(string $httpmethod): void {
        $stepsettings = [
            'url' => 'http://http_post_action_step.example.com/badurl',
            'httpmethod' => $httpmethod,
            'httpheaders' => 'My-Special-Header: {headervalue}',
            'httpparams' => '',
            'jsonencode' => '0',
            'expectedresponse' => 404,
        ];
        $step = new \tool_trigger\steps\actions\http_post_action_step(json_encode($stepsettings));

        $response = new \GuzzleHttp\Psr7\Response(404, [], json_encode(false), 1.1, 'Huh?');
        $step->set_http_client_handler($this->make_mock_http_handler($response));

        [$status, $stepresults] = $step->execute(null, null, $this->event, []);

        $this->assertTrue($status);
        $this->assertEquals(1, count($this->requestssent));
        $this->assertEquals(404, $stepresults['http_response_status_code']);
        $this->assertEquals('Huh?', $stepresults['http_response_status_message']);
        $this->assertEquals(json_encode(false), $stepresults['http_response_body']);
    }

    /**
     * Test that datafield placeholders in the step's settings are handled properly.
     * Placeholders in the "http headers" setting can go in as-is, but placeholders
     * in the url and http params need to be urlencoded.
     */
    public function test_execute_with_datafields(): void {
        $stepsettings = [
                'url' => 'http://api.example.com/?returnurl={returnurl}&lang=en',
                'httpheaders' => 'My-Special-Header: {headervalue}',
                'httpparams' => 'a={a}&b={b}&c={c}&d=1&e={e}',
                'jsonencode' => '0',
        ];
        $step = new \tool_trigger\steps\actions\http_post_action_step(json_encode($stepsettings));

        $response = new \GuzzleHttp\Psr7\Response(200, [], 'OK', 1.1, 'All good');
        $step->set_http_client_handler($this->make_mock_http_handler($response));

        // In actual use, these might be datafields added by previous workflow steps.
        $prevstepresults = [
            'headervalue' => 'Check check 1 2 1 2',
            // Check that this gets properly urlencoded.
            'returnurl' => 'http://returnurl.example.com?id=35&lang=en',
            // Check that these get properly urlencoded.
            'a' => '1005',
            'b' => '?.&=;',
            'c' => 'c',
            'e' => null,
        ];

        [$status] = $step->execute(null, null, $this->event, $prevstepresults);

        $this->assertTrue($status);
        $this->assertEquals(1, count($this->requestssent));

        // Inspect the (mock) requests sent, to check that the substitutions were successful.
        $request = $this->requestssent[0]['request'];

        // The datafield in the header line didn't need to be urlencoded, so it should be exactly the same.
        $this->assertEquals(
            $prevstepresults['headervalue'],
            $request->getHeaderLine('My-Special-Header')
        );

        // The "returnurl" datafield in the request URL should be urlencoded.
        $this->assertEquals(
            "http://api.example.com/?returnurl=http%3A%2F%2Freturnurl.example.com%3Fid%3D35%26lang%3Den&lang=en",
            (string) $request->getUri()
        );

        // The datafields in the request body should also be urlencoded.
        $this->assertEquals(
            "a=1005&b=%3F.%26%3D%3B&c=c&d=1&e=",
            $request->getBody()->getContents()
        );
    }

    /**
     * Test that datafield placeholders in the step's settings are handled properly
     * and that the parameters data is correctly converted into JSON.
     * Placeholders in the "http headers" setting can go in as-is, but placeholders
     * in the url and http params need to be urlencoded.
     */
    public function test_execute_with_datafields_json(): void {
        $stepsettings = [
                'url' => 'http://api.example.com/?returnurl={returnurl}&lang=en',
                'httpheaders' => 'My-Special-Header: {headervalue}',
                'httpparams' => 'a={a}&b={b}&c={c}&d=1&e={e}',
                'jsonencode' => '1',
        ];
        $step = new \tool_trigger\steps\actions\http_post_action_step(json_encode($stepsettings));

        $response = new \GuzzleHttp\Psr7\Response(200, [], 'OK', 1.1, 'All good');
        $step->set_http_client_handler($this->make_mock_http_handler($response));

        // In actual use, these might be datafields added by previous workflow steps.
        $prevstepresults = [
                'headervalue' => 'Check check 1 2 1 2',
                // Check that this gets properly urlencoded.
                'returnurl' => 'http://returnurl.example.com?id=35&lang=en',
                // Check that these get properly urlencoded.
                'a' => '1005',
                'b' => '?.&=;',
                'c' => 'c',
                'e' => null,
        ];

        [$status] = $step->execute(null, null, $this->event, $prevstepresults);

        $this->assertTrue($status);
        $this->assertEquals(1, count($this->requestssent));

        // Inspect the (mock) requests sent, to check that the substitutions were successful.
        $request = $this->requestssent[0]['request'];

        // The datafield in the header line didn't need to be urlencoded, so it should be exactly the same.
        $this->assertEquals(
            $prevstepresults['headervalue'],
            $request->getHeaderLine('My-Special-Header')
        );

        // The "returnurl" datafield in the request URL should be urlencoded.
        $this->assertEquals(
            "http://api.example.com/?returnurl=http%3A%2F%2Freturnurl.example.com%3Fid%3D35%26lang%3Den&lang=en",
            (string) $request->getUri()
        );

        // The datafields in the request body should be JSON encoded.
        $this->assertEquals(
            '{"a":"1005","b":"?.","c":"c","d":"1","e":""}',
            $request->getBody()->getContents()
        );
    }
}
