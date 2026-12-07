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

namespace tool_trigger\steps\actions;

/**
 * HTTP action step class.
 * @package    tool_trigger
 * @copyright  Matt Porritt <mattp@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_post_action_step extends base_action_step {
    use \tool_trigger\helper\datafield_manager;

    /**
     * Supported HTTP methods.
     */
    const SUPPORTED_HTTP_METHODS = [
        'POST' => 'POST',
        'GET' => 'GET',
        'PUT' => 'PUT',
        'DELETE' => 'DELETE',
        'PATCH' => 'PATCH',
    ];

    /**
     * @var string The target URL for the HTTP request.
     */
    protected $url;

    /**
     * @var string The HTTP method to use (e.g., GET, POST, PUT, DELETE).
     */
    protected $httpmethod;

    /**
     * @var array|null An associative array of HTTP headers to send with the request.
     */
    protected $headers;

    /**
     * @var array|null Parameters to include in the HTTP request body or query string.
     */
    protected $params;

    /**
     * @var mixed|null Handler instance or resource for executing the HTTP request.
     */
    private $httphandler = null;

    /**
     * @var mixed Expected format or value of the HTTP response.
     */
    private $expectedresponse;

    /**
     * @var bool Whether to JSON-encode the request body before sending.
     */
    private $jsonencode;

    /**
     * The fields supplied by this step.
     *
     * @var array
     */
    private static $stepfields = [
        'http_response_status_code',
        'http_response_status_message',
        'http_response_body',
    ];

    #[\Override]
    protected function init() {
        $this->url = $this->data['url'];
        $this->httpmethod = !empty($this->data['httpmethod']) ? $this->data['httpmethod'] : 'POST';
        $this->headers = $this->data['httpheaders'];
        $this->params = $this->data['httpparams'];
        $this->jsonencode = $this->data['jsonencode'];
        // Legacy steps may not have this set.
        if (!empty($this->data['expectedresponse'])) {
            $this->expectedresponse = $this->data['expectedresponse'];
        } else {
            $this->expectedresponse = 200;
        }
    }

    /**
     * Returns the step name.
     *
     * @return string human readable step name.
     */
    public static function get_step_name() {
        return get_string('httppostactionstepname', 'tool_trigger');
    }

    /**
     * Returns the step name.
     *
     * @return string human readable step name.
     */
    public static function get_step_desc() {
        return get_string('httppostactionstepdesc', 'tool_trigger');
    }

    /**
     * Kinda hacky... unit testing requires us to specify a different http handler for guzzle to use.
     * That's really the only reason we need this method!
     *
     * @param callable $handler
     */
    public function set_http_client_handler($handler) {
        $this->httphandler = $handler;
    }

    /**
     * Instantiate an http client.
     *
     * @return \GuzzleHttp\Client
     */
    public function get_http_client() {
        $clientconfig = [];
        if ($this->httphandler) {
            $clientconfig['handler'] = $this->httphandler;
        }

        return new \GuzzleHttp\Client($clientconfig);
    }

    #[\Override]
    public function execute($step, $trigger, $event, $stepresults) {
        $this->update_datafields($event, $stepresults);

        $headers = $this->render_datafields($this->headers);
        $headers = explode("\n", str_replace("\r\n", "\n", $headers));
        $headers = \GuzzleHttp\Utils::headersFromLines($headers);
        // ... urlencode the values of any substitutions being placed into the URL
        // or the POST params.
        $urlencodecallback = function ($v) {
            return empty($v) ? $v : urlencode($v);
        };

        $url = $this->render_datafields($this->url, null, null, $urlencodecallback);

        // TODO: This may need some tweaking. If this is going to just be a normal POST
        // request, then the user has to provide us with something like
        // "val1={tag1}&val2={tag2}&val3=something", which is not great to type.
        if ($this->jsonencode == 0) {
            // Optionally JSON encode parameters.
            $params = $this->render_datafields($this->params, null, null, $urlencodecallback);
        } else {
            $formparams = $this->render_datafields($this->params, null, null, null);
            parse_str($formparams, $output);
            $params = json_encode($output);
        }

        $request = new \GuzzleHttp\Psr7\Request($this->httpmethod, $url, $headers, $params);
        $client = $this->get_http_client();

        try {
            $response = $client->send($request);
        } catch (\GuzzleHttp\Exception\BadResponseException $e) {
            $response = $e->getResponse();
        }

        $stepresults['http_response_status_code'] = $response->getStatusCode();
        $stepresults['http_response_status_message'] = $response->getReasonPhrase();
        $stepresults['http_response_body'] = $response->getBody()->getContents();

        if ($response->getStatusCode() != $this->expectedresponse) {
            // If we weren't expecting this response, throw an exception.
            // The error will be caught and rerun.
            throw new \invalid_response_exception(
                "HTTP Response code expected was {$this->expectedresponse}, received {$response->getStatusCode()}"
            );
        }

        return [true, $stepresults];
    }

    #[\Override]
    public function form_definition_extra($form, $mform, $customdata) {

        // URL.
        $attributes = ['size' => '50', 'placeholder' => 'https://www.example.com/api', 'type' => 'url'];
        $mform->addElement('text', 'url', get_string('httpostactionurl', 'tool_trigger'), $attributes);
        // PARAM_URL will reject some templated urls.
        // TODO: Put some validation on this field?
        $mform->setType('url', PARAM_RAW_TRIMMED);
        $mform->addRule('url', get_string('required'), 'required');
        $mform->addHelpButton('url', 'httpostactionurl', 'tool_trigger');

        // HTTP method.
        $mform->addElement('select', 'httpmethod', get_string('httpostmethod', 'tool_trigger'), self::SUPPORTED_HTTP_METHODS);
        $mform->setType('httpmethod', PARAM_TEXT);
        $mform->addHelpButton('httpmethod', 'httpostmethod', 'tool_trigger');

        // Headers.
        $attributes = ['cols' => '50', 'rows' => '2'];
        $mform->addElement('textarea', 'httpheaders', get_string('httpostactionheaders', 'tool_trigger'), $attributes);
        $mform->setType('httpheaders', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('httpheaders', 'httpostactionheaders', 'tool_trigger');

        // Params.
        $attributes = ['cols' => '50', 'rows' => '5'];
        $mform->addElement('textarea', 'httpparams', get_string('httpostactionparams', 'tool_trigger'), $attributes);
        $mform->setType('httpparams', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('httpparams', 'httpostactionparams', 'tool_trigger');

        // Params as JSON.
        $mform->addElement(
            'advcheckbox',
            'jsonencode',
            get_string('jsonencode', 'tool_trigger'),
            'Enable',
            [],
            [0, 1]
        );
        $mform->setType('jsonencode', PARAM_INT);
        $mform->addHelpButton('jsonencode', 'jsonencode', 'tool_trigger');
        $mform->setDefault('jsonencode', 0);

        // Expected header response.
        $attributes = ['size' => 3];
        $mform->addElement('text', 'expectedresponse', get_string('expectedresponse', 'tool_trigger'), $attributes);
        $mform->setType('expectedresponse', PARAM_INT);
        $mform->addHelpButton('expectedresponse', 'expectedresponse', 'tool_trigger');
        $mform->setDefault('expectedresponse', 200);
    }

    #[\Override]
    public static function add_privacy_metadata($collection, $privacyfields) {
        return $collection->add_external_location_link(
            'http_post_action_step',
            $privacyfields,
            'step_action_httppost:privacy:desc'
        );
    }

    /**
     * Get a list of fields this step provides.
     *
     * @return array $stepfields The fields this step provides.
     */
    public static function get_fields() {
        return self::$stepfields;
    }
}
