<?php
/**
 * Retry TCMS and Moodle resource cleanup for requester-cancelled sessions.
 *
 * @package    local_tm_course
 */
namespace local_tm_course\task;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../dedicated_session_cancel.php');

class retry_dedicated_session_cancel extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('task_retry_dedicated_session_cancel', 'local_tm_course');
    }

    public function execute() {
        \local_tm_course\dedicated_session_cancel::retry_pending();
    }
}
