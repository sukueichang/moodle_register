<?php
/**
 * A dedicated-class requester cancelled one of their sessions.
 *
 * @package    local_tm_course
 */
namespace local_tm_course\event;

defined('MOODLE_INTERNAL') || die();

class dedicated_session_cancelled extends \core\event\base {

    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_tm_course_sessions';
    }

    public static function get_name() {
        return get_string('event_dedicated_session_cancelled', 'local_tm_course');
    }

    public function get_description() {
        $reservationid = (int) ($this->other['reservationid'] ?? 0);
        $reason = trim((string) ($this->other['reason'] ?? ''));
        return "The user with id '{$this->userid}' cancelled dedicated-class session "
            . "'{$this->objectid}' from application '{$reservationid}'. Reason: {$reason}";
    }

    public function get_url() {
        $reservationid = (int) ($this->other['reservationid'] ?? 0);
        if ($reservationid <= 0) {
            return new \moodle_url('/local/tm_course/index.php');
        }
        return new \moodle_url('/local/tm_course/reservation/tracking_detail.php', [
            'type' => 'custom',
            'id' => $reservationid,
        ]);
    }

    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['reservationid'])) {
            throw new \coding_exception('The reservationid value must be set in other.');
        }
    }
}
