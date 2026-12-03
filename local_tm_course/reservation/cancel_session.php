<?php
/**
 * POST endpoint shared by the tracking detail and the homepage calendar.
 *
 * @package    local_tm_course
 */
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/local/tm_course/classes/dedicated_session_cancel.php');

use local_tm_course\dedicated_session_cancel;

require_login();
require_sesskey();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_course/reservation/cancel_session.php'));

$sessionid = required_param('sessionid', PARAM_INT);
$reason = required_param('cancel_reason', PARAM_TEXT);
$returnto = optional_param('returnto', '', PARAM_LOCALURL);

$back = new moodle_url('/local/tm_course/index.php');
if ($returnto !== '') {
    $back = new moodle_url($returnto);
}

try {
    dedicated_session_cancel::cancel($sessionid, (int) $USER->id, $reason);
    redirect(
        $back,
        get_string('session_cancel_done', 'local_tm_course'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
} catch (moodle_exception $ex) {
    $message = $ex->getMessage();
    if (!empty($ex->errorcode)) {
        try {
            $message = get_string($ex->errorcode, 'local_tm_course', $ex->a);
        } catch (\Throwable $ignored) {
            $message = $ex->getMessage();
        }
    }
    redirect($back, $message, null, \core\output\notification::NOTIFY_ERROR);
}
