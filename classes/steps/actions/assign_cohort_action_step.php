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

defined('MOODLE_INTERNAL') || die;
require_once($CFG->dirroot . '/cohort/lib.php');

/**
 * Cohort assignment action step class.
 *
 * @package    tool_trigger
 * @copyright  Paul Damiani <pauldamiani@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_cohort_action_step extends base_action_step {
    use \tool_trigger\helper\datafield_manager;

    /** User field.
     * @var int
     */
    protected $useridfield;

    /**
     * Cohort field.
     * @var int
     */
    protected $cohortidfield;

    /**
     * The fields supplied by this step.
     *
     * @var array
     */
    private static $stepfields = [];

    /**
     * Returns the step name.
     *
     * @return string human readable step name.
     */
    public static function get_step_name() {
        return get_string('assigncohortactionstepname', 'tool_trigger');
    }

    /**
     * Returns the step name.
     *
     * @return string human readable step name.
     */
    public static function get_step_desc() {
        return get_string('assigncohortactionstepdesc', 'tool_trigger');
    }

    #[\Override]
    protected function init() {
        $this->useridfield = $this->data['useridfield'];
        $this->cohortidfield = $this->data['cohortidfield'];
    }

    #[\Override]
    public function execute($step, $trigger, $event, $stepresults) {

        $datafields = $this->get_datafields($event, $stepresults);

        cohort_add_member($this->cohortidfield, $datafields[$this->useridfield]);

        return [true, $stepresults];
    }

    /**
     * {@inheritDoc}
     * @see \tool_trigger\steps\base\base_step::form_definition_extra()
     * @param \moodleform $form The workflow step form.
     * @param \MoodleQuickForm $mform The form element container.
     * @param mixed $customdata Additional form data.
     */
    public function form_definition_extra($form, $mform, $customdata) {
        $mform->addElement('text', 'useridfield', get_string('step_lookup_user_useridfield', 'tool_trigger'));
        $mform->setType('useridfield', PARAM_ALPHANUMEXT);
        $mform->addRule('useridfield', get_string('required'), 'required');
        $mform->setDefault('useridfield', 'userid');

        $mform->addElement('text', 'cohortidfield', get_string('cohortidfield', 'tool_trigger'));
        $mform->setType('cohortidfield', PARAM_INT);
        $mform->addRule('cohortidfield', get_string('required'), 'required');
        $mform->setDefault('cohortidfield', '0');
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
