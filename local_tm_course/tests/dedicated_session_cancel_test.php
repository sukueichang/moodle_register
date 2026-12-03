<?php
/**
 * Requester cancellation of an approved dedicated-class session.
 *
 * @package    local_tm_course
 * @category   test
 */
namespace local_tm_course;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/tm_course/classes/dedicated_session_cancel.php');
require_once($CFG->dirroot . '/local/tm_course/classes/session_manager.php');
require_once($CFG->dirroot . '/local/tm_course/classes/enrolment_manager.php');
require_once($CFG->dirroot . '/local/tm_course/classes/reservation_application.php');
require_once($CFG->dirroot . '/local/tm_course/classes/tcms_sync_manager.php');
require_once($CFG->dirroot . '/local/tm_course/classes/attendance_manager.php');
require_once($CFG->dirroot . '/group/lib.php');

/**
 * @covers \local_tm_course\dedicated_session_cancel
 */
class dedicated_session_cancel_test extends \advanced_testcase {

    /** @var \phpunit_message_sink|null */
    private $messagesink;

    /** @var \phpunit_message_sink|null */
    private $eventsink;

    /** @var array{tcms:int[],resources:int[]} */
    private $calls = ['tcms' => [], 'resources' => []];

    public function tearDown() {
        dedicated_session_cancel::$phpunit_tcms_delete = null;
        dedicated_session_cancel::$phpunit_resource_cleanup = null;
        parent::tearDown();
    }

    public function test_owner_can_cancel_future_session_with_no_current_learners(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Owner']);
        $approver = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->assign_approve($owner);
        $this->assign_approve($approver);
        $start = time() + 10 * DAYSECS;
        $built = $this->build_dedicated($owner, $other, $start, 42);
        $this->insert_enrol($built['sessionid'], (int) $other->id, session_manager::ENROL_CANCELLED, []);
        $this->insert_enrol($built['sessionid'], (int) $approver->id, session_manager::ENROL_REJECTED, []);

        $before = session_manager::get_classroom_last_end_on_date(42, date('Y-m-d', $start));
        $this->assertSame($start + 3600, (int) $before);

        $calls = $this->successful_hooks();
        dedicated_session_cancel::cancel((int) $built['sessionid'], (int) $owner->id, '  Customer postponed  ', $start - 60, 0);

        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $reservation = $DB->get_record('local_tm_course_reservation', ['id' => $built['reservationid']], '*', MUST_EXIST);
        $this->assertSame(1, (int) $session->removed);
        $this->assertSame((int) $owner->id, (int) $session->removedby);
        $this->assertSame($start - 60, (int) $session->removedat);
        $this->assertSame('Customer postponed', (string) $session->removed_reason);
        $this->assertSame((int) $built['reservationid'], (int) $session->source_reservation_id);
        $this->assertSame(0, (int) $session->cancel_tcms_pending);
        $this->assertSame(0, (int) $session->cancel_resources_pending);
        $this->assertSame(1, (int) $session->cancel_notified);
        $this->assertSame(reservation_application::STATUS_CANCELLED, (int) $reservation->status);
        $this->assertSame(session_manager::ENROL_CANCELLED, (int) $DB->get_field('local_tm_course_enrolments', 'status', [
            'sessionid' => $built['sessionid'],
            'userid' => $other->id,
        ]));
        $this->assertSame(session_manager::ENROL_REJECTED, (int) $DB->get_field('local_tm_course_enrolments', 'status', [
            'sessionid' => $built['sessionid'],
            'userid' => $approver->id,
        ]));
        $this->assertArrayNotHasKey($built['sessionid'], session_manager::get_sessions());
        $this->assertNull(session_manager::get_classroom_last_end_on_date(42, date('Y-m-d', $start)));
        $this->assertSame([(int) $built['sessionid']], $calls['tcms']);
        $this->assertSame([(int) $built['sessionid']], $calls['resources']);
        $this->assertSame(1, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $calls['seenremoved'][0]]));

        $events = array_values(array_filter($this->eventsink->get_events(), function($event) {
            return $event instanceof \local_tm_course\event\dedicated_session_cancelled;
        }));
        $this->assertCount(1, $events);
        $this->assertSame((int) $built['sessionid'], (int) $events[0]->objectid);
        $this->assertSame((int) $owner->id, (int) $events[0]->userid);

        $toreviewer = $this->messages_for((int) $approver->id);
        $this->assertCount(1, $toreviewer);
        $this->assertStringContainsString((string) $session->name, $toreviewer[0]);
        $this->assertStringContainsString('Customer postponed', $toreviewer[0]);
        $this->assertStringContainsString(fullname($owner), $toreviewer[0]);
        $this->assertSame([], $this->messages_for((int) $owner->id));
        $this->assertSame([], $this->messages_for((int) $other->id));

        $this->messagesink->clear();
        $this->assertSame(0, dedicated_session_cancel::retry_pending());
        $this->assertSame([], $this->messages_for((int) $approver->id));
        $this->assertSame([(int) $built['sessionid']], $calls['tcms']);
    }

    public function test_other_sales_and_site_admin_cannot_use_requester_cancel(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $built = $this->build_dedicated($owner, $other, time() + DAYSECS, 0);
        $this->expect_refusal($built['sessionid'], (int) $other->id, 'session_cancel_not_owner');
        $this->setAdminUser();
        global $USER;
        $this->expect_refusal($built['sessionid'], (int) $USER->id, 'session_cancel_not_owner');
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $this->assertSame(0, (int) $session->removed);
        $this->assertEmpty($session->removed_reason);
        $this->assertSame(0, $this->hook_calls());
    }

    public function test_every_current_learner_type_blocks_and_history_does_not(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $learner = $this->getDataGenerator()->create_user();
        $cases = [
            [session_manager::ENROL_PENDING, ['placeholder_seq' => 3], 'session_cancel_has_learners'],
            [session_manager::ENROL_APPROVED, ['prereq_absence_hold' => 1], 'session_cancel_has_learners'],
            [session_manager::ENROL_WAITLISTED, [], 'session_cancel_has_learners'],
            [session_manager::ENROL_PENDING, ['reservation_initial_enrol' => 1], 'session_cancel_has_learners'],
            [session_manager::ENROL_CANCELLED, ['placeholder_seq' => 4, 'prereq_absence_hold' => 1], ''],
            [session_manager::ENROL_REJECTED, ['reservation_initial_enrol' => 1], ''],
        ];
        foreach ($cases as $index => $case) {
            $built = $this->build_dedicated($owner, $learner, time() + DAYSECS + $index, 0, 'Learner case ' . $index);
            $this->insert_enrol($built['sessionid'], (int) $learner->id, $case[0], $case[1]);
            if ($case[2] === '') {
                dedicated_session_cancel::cancel($built['sessionid'], (int) $owner->id, 'History only', null, 0);
                $this->assertSame(1, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $built['sessionid']]));
                $this->assertSame($case[0], (int) $DB->get_field('local_tm_course_enrolments', 'status', [
                    'sessionid' => $built['sessionid'],
                    'userid' => $learner->id,
                ]));
            } else {
                $this->expect_refusal($built['sessionid'], (int) $owner->id, $case[2]);
                $this->assertSame(0, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $built['sessionid']]));
            }
        }
    }

    public function test_ineligible_sessions_are_refused_without_writes(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $now = time();
        $publicid = $this->insert_session('Public', $now + DAYSECS, 0, 0, session_manager::SESSION_KIND_STANDARD);
        $this->expect_refusal($publicid, (int) $owner->id, 'session_cancel_not_dedicated');

        $closed = $this->build_dedicated($owner, $owner, $now + DAYSECS, 0, 'Room block');
        $DB->set_field('local_tm_course_sessions', 'session_kind', session_manager::SESSION_KIND_ROOM_CLOSED, ['id' => $closed['sessionid']]);
        $this->expect_refusal($closed['sessionid'], (int) $owner->id, 'session_cancel_not_dedicated');

        $started = $this->build_dedicated($owner, $owner, $now - 60, 0, 'Started');
        $this->expect_refusal($started['sessionid'], (int) $owner->id, 'session_cancel_started', $now);

        $ended = $this->build_dedicated($owner, $owner, $now - DAYSECS, 0, 'Ended');
        $this->expect_refusal($ended['sessionid'], (int) $owner->id, 'session_cancel_started', $now);

        $pending = $this->build_dedicated($owner, $owner, $now + DAYSECS, 0, 'Pending application');
        $DB->set_field('local_tm_course_reservation', 'status', reservation_application::STATUS_PENDING, ['id' => $pending['reservationid']]);
        $this->expect_refusal($pending['sessionid'], (int) $owner->id, 'session_cancel_not_approved');

        $archived = $this->build_dedicated($owner, $owner, $now + DAYSECS, 0, 'Archived');
        $DB->set_field('local_tm_course_reservation', 'archived', 1, ['id' => $archived['reservationid']]);
        $this->expect_refusal($archived['sessionid'], (int) $owner->id, 'session_cancel_archived');

        $this->assertSame(0, $this->hook_calls());
        $full = $this->build_dedicated($owner, $owner, $now + DAYSECS, 0, 'Full but future');
        $DB->set_field('local_tm_course_sessions', 'status', session_manager::STATUS_FULL, ['id' => $full['sessionid']]);
        dedicated_session_cancel::cancel($full['sessionid'], (int) $owner->id, 'Still future', $now, 0);
        $this->assertSame(1, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $full['sessionid']]));
        $this->assertSame(2, $this->hook_calls());
    }

    public function test_blank_reason_is_refused_before_any_change(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $built = $this->build_dedicated($owner, $owner, time() + DAYSECS, 0);
        $this->expect_refusal($built['sessionid'], (int) $owner->id, 'session_cancel_reason_required', null, '   ');
        $this->expect_refusal($built['sessionid'], (int) $owner->id, 'session_cancel_reason_toolong', null, str_repeat('a', 1001));
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $this->assertSame(0, (int) $session->removed);
        $this->assertSame(0, (int) $session->cancel_tcms_pending);
        $this->assertSame(0, $this->hook_calls());
    }

    public function test_both_entries_post_the_same_cancel_endpoint(): void {
        global $CFG;
        $index = file_get_contents($CFG->dirroot . '/local/tm_course/index.php');
        $detail = file_get_contents($CFG->dirroot . '/local/tm_course/reservation/tracking_detail.php');
        $calendar = file_get_contents($CFG->dirroot . '/local/tm_course/calendar_events.php');
        $endpoint = file_get_contents($CFG->dirroot . '/local/tm_course/reservation/cancel_session.php');
        $this->assertNotFalse(strpos($index, '/local/tm_course/reservation/cancel_session.php'));
        $this->assertNotFalse(strpos($detail, '/local/tm_course/reservation/cancel_session.php'));
        $this->assertNotFalse(strpos($index, 'tm-dedicated-cancel-modal'));
        $this->assertNotFalse(strpos($index, 'canRequesterCancel'));
        $this->assertNotFalse(strpos($index, 'data-cancel-sid'));
        $this->assertNotFalse(strpos($detail, 'tm-dedicated-cancel-modal'));
        $this->assertNotFalse(strpos($detail, 'name="cancel_reason"'));
        $this->assertNotFalse(strpos($detail, 'session_cancel_irreversible'));
        $this->assertNotFalse(strpos($calendar, 'canRequesterCancel'));
        $this->assertNotFalse(strpos($endpoint, 'require_sesskey()'));
        $this->assertNotFalse(strpos($endpoint, 'dedicated_session_cancel::cancel'));
        $this->assertFalse(strpos($endpoint, 'delete_session('));
        $this->assertNotFalse(strpos($detail, '(int)$reservation->requesterid !== (int)$USER->id'));
    }

    public function test_partial_cancel_keeps_application_and_final_cancel_closes_it(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $first = $this->build_dedicated($owner, $owner, time() + DAYSECS, 7, 'Morning');
        $second = $this->insert_session('Afternoon', time() + DAYSECS + 7200, (int) $first['reservationid'], (int) $owner->id, session_manager::SESSION_KIND_STANDARD, 7);
        dedicated_session_cancel::cancel($first['sessionid'], (int) $owner->id, 'Morning only', null, 0);
        $this->assertSame(reservation_application::STATUS_APPROVED, (int) $DB->get_field(
            'local_tm_course_reservation',
            'status',
            ['id' => $first['reservationid']]
        ));
        $this->assertSame(0, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $second]));
        dedicated_session_cancel::cancel($second, (int) $owner->id, 'Afternoon too', null, 0);
        $this->assertSame(reservation_application::STATUS_CANCELLED, (int) $DB->get_field(
            'local_tm_course_reservation',
            'status',
            ['id' => $first['reservationid']]
        ));
        $this->assertSame(1, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $first['sessionid']]));
        $this->assertSame(1, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $second]));
    }

    public function test_session_lock_blocks_enrol_and_cancel_until_released(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $learner = $this->getDataGenerator()->create_user();
        $built = $this->build_dedicated($owner, $owner, time() + 3 * DAYSECS, 0);
        $lock = session_manager::acquire_plugin_lock(session_manager::session_lock_name($built['sessionid']), 0);
        try {
            $this->expect_refusal($built['sessionid'], (int) $owner->id, 'session_cancel_lock_timeout');
            try {
                enrolment_manager::enrol($built['sessionid'], (int) $learner->id, 'Acme', [], 0);
                $this->fail('Enrolment should wait on the same session lock');
            } catch (\moodle_exception $e) {
                $this->assertSame('session_cancel_lock_timeout', $e->errorcode);
            }
        } finally {
            $lock->release();
        }
        $this->assertSame(0, $DB->count_records('local_tm_course_enrolments', ['sessionid' => $built['sessionid']]));
        $this->assertSame(0, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $built['sessionid']]));

        $this->insert_enrol($built['sessionid'], (int) $learner->id, session_manager::ENROL_PENDING, []);
        $this->expect_refusal($built['sessionid'], (int) $owner->id, 'session_cancel_has_learners');
        $DB->delete_records('local_tm_course_enrolments', ['sessionid' => $built['sessionid']]);

        dedicated_session_cancel::cancel($built['sessionid'], (int) $owner->id, 'Locked then empty', null, 0);
        $this->expect_refusal($built['sessionid'], (int) $owner->id, 'session_cancel_already');
        try {
            enrolment_manager::enrol($built['sessionid'], (int) $learner->id, 'Acme', [], 0);
            $this->fail('A removed session must refuse a new enrolment');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_session_removed_readonly', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('local_tm_course_enrolments', ['sessionid' => $built['sessionid']]));
    }

    public function test_cleanup_failure_is_stored_and_retry_does_not_repeat_notice_or_other_sessions(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $approver = $this->getDataGenerator()->create_user();
        $this->assign_approve($approver);
        $built = $this->build_dedicated($owner, $owner, time() + DAYSECS, 0, 'Retry me');
        $other = $this->build_dedicated($owner, $owner, time() + 2 * DAYSECS, 0, 'Leave me');
        $tcmsattempts = 0;
        $resourceattempts = 0;
        dedicated_session_cancel::$phpunit_tcms_delete = function(\stdClass $session) use (&$tcmsattempts, $built, $other) {
            $tcmsattempts++;
            $this->assertSame($built['sessionid'], (int) $session->id);
            $this->assertNotSame($other['sessionid'], (int) $session->id);
            if ($tcmsattempts === 1) {
                return ['ok' => false, 'error' => 'tcms down'];
            }
            return ['ok' => true, 'error' => ''];
        };
        dedicated_session_cancel::$phpunit_resource_cleanup = function(\stdClass $session) use (&$resourceattempts, $built) {
            $resourceattempts++;
            $this->assertSame($built['sessionid'], (int) $session->id);
            if ($resourceattempts < 3) {
                return ['ok' => false, 'error' => 'group busy'];
            }
            return ['ok' => true, 'error' => ''];
        };

        dedicated_session_cancel::cancel($built['sessionid'], (int) $owner->id, 'Need a retry', null, 0);
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $this->assertSame(1, (int) $session->removed);
        $this->assertSame(1, (int) $session->cancel_tcms_pending);
        $this->assertSame(1, (int) $session->cancel_resources_pending);
        $this->assertSame(1, (int) $session->cancel_notified);
        $this->assertStringContainsString('tcms down', (string) $session->cancel_cleanup_error);
        $this->assertStringContainsString('group busy', (string) $session->cancel_cleanup_error);
        $this->assertCount(1, $this->messages_for((int) $approver->id));

        $this->assertSame(1, dedicated_session_cancel::retry_pending());
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $this->assertSame(0, (int) $session->cancel_tcms_pending);
        $this->assertSame(1, (int) $session->cancel_resources_pending);
        $this->assertStringContainsString('group busy', (string) $session->cancel_cleanup_error);
        $this->assertStringNotContainsString('tcms down', (string) $session->cancel_cleanup_error);

        $this->assertSame(1, dedicated_session_cancel::retry_pending());
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $this->assertSame(0, (int) $session->cancel_resources_pending);
        $this->assertSame(0, (int) $session->cancel_tcms_pending);
        $this->assertSame('', trim((string) $session->cancel_cleanup_error));
        $this->assertSame(2, $tcmsattempts);
        $this->assertSame(3, $resourceattempts);
        $this->assertCount(1, $this->messages_for((int) $approver->id));
        $this->assertSame(0, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $other['sessionid']]));
        $this->assertSame(0, dedicated_session_cancel::retry_pending());
    }

    public function test_real_group_cleanup_runs_after_the_local_row_is_removed(): void {
        global $DB;
        $this->begin();
        dedicated_session_cancel::$phpunit_tcms_delete = null;
        dedicated_session_cancel::$phpunit_resource_cleanup = null;
        $owner = $this->getDataGenerator()->create_user();
        $built = $this->build_dedicated($owner, $owner, time() + DAYSECS, 0, 'With group');
        $courseid = (int) $DB->get_field('local_tm_course_sessions', 'courseid', ['id' => $built['sessionid']]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $courseid, 'name' => 'TM cancel group']);
        $groupid = (int) $group->id;
        $DB->set_field('local_tm_course_sessions', 'groupid', $groupid, ['id' => $built['sessionid']]);

        dedicated_session_cancel::cancel($built['sessionid'], (int) $owner->id, 'Clear the group', null, 0);
        $this->assertFalse($DB->record_exists('groups', ['id' => $groupid]));
        $this->assertSame(0, (int) $DB->get_field('local_tm_course_sessions', 'cancel_resources_pending', ['id' => $built['sessionid']]));
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        attendance_manager::cleanup_session_resources($session);
        $this->assertSame(1, (int) $session->removed);
    }

    public function test_history_keeps_actor_and_leaves_admin_removal_blank(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $learner = $this->getDataGenerator()->create_user();
        $built = $this->build_dedicated($owner, $owner, time() + DAYSECS, 0, 'History row');
        dedicated_session_cancel::cancel($built['sessionid'], (int) $owner->id, 'Shown on tracking', null, 0);
        $session = $DB->get_record('local_tm_course_sessions', ['id' => $built['sessionid']], '*', MUST_EXIST);
        $history = dedicated_session_cancel::history($session);
        $this->assertTrue($history['removed']);
        $this->assertSame((int) $owner->id, $history['actorid']);
        $this->assertGreaterThan(0, $history['removedat']);
        $this->assertSame('Shown on tracking', $history['reason']);

        $legacy = $this->insert_session('Admin removed', time() + DAYSECS, 0, 2, session_manager::SESSION_KIND_STANDARD);
        $this->insert_enrol($legacy, (int) $learner->id, session_manager::ENROL_APPROVED, []);
        $this->setAdminUser();
        session_manager::delete_session($legacy);
        $legacyrow = $DB->get_record('local_tm_course_sessions', ['id' => $legacy], '*', MUST_EXIST);
        $this->assertSame(1, (int) $legacyrow->removed);
        $this->assertEmpty($legacyrow->removedby);
        $this->assertEmpty($legacyrow->removed_reason);
        $blank = dedicated_session_cancel::history($legacyrow);
        $this->assertTrue($blank['removed']);
        $this->assertSame(0, $blank['actorid']);
        $this->assertSame('', $blank['reason']);
        $this->assertSame(session_manager::ENROL_APPROVED, (int) $DB->get_field('local_tm_course_enrolments', 'status', [
            'sessionid' => $legacy,
        ]));
        $this->assertSame(0, dedicated_session_cancel::retry_pending());
    }

    public function test_existing_cancel_paths_still_behave(): void {
        global $DB;
        $this->begin();
        $owner = $this->getDataGenerator()->create_user();
        $empty = $this->insert_session('Admin empty', time() + DAYSECS, 0, 2, session_manager::SESSION_KIND_STANDARD);
        session_manager::delete_session($empty);
        $this->assertFalse($DB->record_exists('local_tm_course_sessions', ['id' => $empty]));

        $course = $this->getDataGenerator()->create_course();
        $reservationid = $this->insert_reservation((int) $owner->id, reservation_application::STATUS_PENDING, (int) $course->id);
        $reservation = $DB->get_record('local_tm_course_reservation', ['id' => $reservationid], '*', MUST_EXIST);
        reservation_application::cancel_by_requester($reservation, (int) $owner->id);
        $this->assertSame(reservation_application::STATUS_CANCELLED, (int) $DB->get_field(
            'local_tm_course_reservation',
            'status',
            ['id' => $reservationid]
        ));

        $sessionid = $this->insert_session('Batch row', time() + DAYSECS, 0, (int) $owner->id, session_manager::SESSION_KIND_STANDARD);
        $learner = $this->getDataGenerator()->create_user();
        $enrolid = $this->insert_enrol($sessionid, (int) $learner->id, session_manager::ENROL_PENDING, [
            'batch_submittedby' => (int) $owner->id,
        ]);
        enrolment_manager::cancel_by_batch_submitter($enrolid, (int) $owner->id);
        $this->assertSame(session_manager::ENROL_CANCELLED, (int) $DB->get_field('local_tm_course_enrolments', 'status', ['id' => $enrolid]));
        $this->assertSame(0, (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $sessionid]));
    }

    public function test_schema_upgrade_and_old_removed_rows_stay_compatible(): void {
        global $DB, $CFG;
        $this->begin();
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('local_tm_course_sessions');
        foreach ([
            'removedby',
            'removedat',
            'removed_reason',
            'cancel_tcms_pending',
            'cancel_resources_pending',
            'cancel_notified',
            'cancel_cleanup_error',
        ] as $fieldname) {
            $this->assertTrue($dbman->field_exists($table, new \xmldb_field($fieldname)), $fieldname);
        }
        $upgrade = file_get_contents($CFG->dirroot . '/local/tm_course/db/upgrade.php');
        $install = file_get_contents($CFG->dirroot . '/local/tm_course/db/install.xml');
        $this->assertNotFalse(strpos($upgrade, '2026120305'));
        $this->assertNotFalse(strpos($upgrade, 'removed_reason'));
        $this->assertNotFalse(strpos($install, 'removedby'));
        $version = file_get_contents($CFG->dirroot . '/local/tm_course/version.php');
        $this->assertNotFalse(strpos($version, '2026120305'));
        $this->assertNotFalse(strpos($version, '5.29.25'));

        $legacy = $this->insert_session('Already gone', time() + DAYSECS, 0, 2, session_manager::SESSION_KIND_STANDARD);
        $DB->set_field('local_tm_course_sessions', 'removed', 1, ['id' => $legacy]);
        $row = $DB->get_record('local_tm_course_sessions', ['id' => $legacy], '*', MUST_EXIST);
        $history = dedicated_session_cancel::history($row);
        $this->assertSame(0, $history['actorid']);
        $this->assertSame('', $history['reason']);
        $this->assertSame(0, dedicated_session_cancel::retry_pending());

        $outcome = tcms_sync_manager::remote_delete_outcome(['ok' => false, 'error' => 'HTTP 404 not found']);
        $this->assertTrue($outcome['ok']);
        $failed = tcms_sync_manager::remote_delete_outcome(['ok' => false, 'error' => 'HTTP 500']);
        $this->assertFalse($failed['ok']);
    }

    private function begin(): void {
        $this->resetAfterTest(true);
        $this->messagesink = $this->redirectMessages();
        $this->eventsink = $this->redirectEvents();
        $this->successful_hooks();
    }

    /**
     * @return array{tcms:int[],resources:int[],seenremoved:int[]}
     */
    private function successful_hooks(): array {
        $this->calls = ['tcms' => [], 'resources' => [], 'seenremoved' => []];
        dedicated_session_cancel::$phpunit_tcms_delete = function(\stdClass $session) {
            global $DB;
            $this->calls['tcms'][] = (int) $session->id;
            $this->calls['seenremoved'][] = (int) $session->id;
            $removed = (int) $DB->get_field('local_tm_course_sessions', 'removed', ['id' => $session->id]);
            if ($removed !== 1) {
                throw new \RuntimeException('TCMS delete ran before the local cancel committed');
            }
            return ['ok' => true, 'error' => ''];
        };
        dedicated_session_cancel::$phpunit_resource_cleanup = function(\stdClass $session) {
            $this->calls['resources'][] = (int) $session->id;
            return ['ok' => true, 'error' => ''];
        };
        return $this->calls;
    }

    private function hook_calls(): int {
        return count($this->calls['tcms']) + count($this->calls['resources']);
    }

    private function assign_approve(\stdClass $user): void {
        $context = \context_system::instance();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/tm_course:approve', CAP_ALLOW, $roleid, $context->id, true);
        role_assign($roleid, (int) $user->id, $context->id);
    }

    /**
     * @return string[]
     */
    private function messages_for(int $userid): array {
        $found = [];
        foreach ($this->messagesink->get_messages() as $message) {
            if ((int) $message->useridto === $userid) {
                $found[] = (string) $message->fullmessage . "\n" . (string) $message->subject;
            }
        }
        return $found;
    }

    private function expect_refusal(int $sessionid, int $userid, string $code, ?int $now = null, string $reason = 'because'): void {
        try {
            dedicated_session_cancel::cancel($sessionid, $userid, $reason, $now, 0);
            $this->fail('Expected ' . $code);
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
        }
    }

    /**
     * @return array{reservationid:int,sessionid:int}
     */
    private function build_dedicated(\stdClass $owner, \stdClass $createdby, int $start, int $classroomid, string $name = 'Dedicated hour'): array {
        $course = $this->getDataGenerator()->create_course();
        $reservationid = $this->insert_reservation((int) $owner->id, reservation_application::STATUS_APPROVED, (int) $course->id);
        $sessionid = $this->insert_session($name, $start, $reservationid, (int) $createdby->id, session_manager::SESSION_KIND_STANDARD, $classroomid, (int) $course->id);
        return ['reservationid' => $reservationid, 'sessionid' => $sessionid];
    }

    private function insert_reservation(int $requesterid, int $status, int $courseid): int {
        global $DB;
        $now = time();
        return (int) $DB->insert_record('local_tm_course_reservation', (object) [
            'requesterid' => $requesterid,
            'courseid' => $courseid,
            'courseids_json' => json_encode([$courseid]),
            'delivery_mode' => 'onsite',
            'teaching_language' => 'zh_tw',
            'learner_source' => 'manual',
            'status' => $status,
            'preferred_starttime' => $now,
            'preferred_endtime' => $now + 3600,
            'timecreated' => $now,
            'timemodified' => $now,
            'calendar_onboarding_seen' => 0,
            'calendar_plan_submitted' => 1,
            'archived' => 0,
            'application_submitted' => 1,
            'timesubmitted' => $now,
        ]);
    }

    private function insert_session(
        string $name,
        int $starttime,
        int $reservationid,
        int $createdby,
        string $kind,
        int $classroomid = 0,
        int $courseid = 0
    ): int {
        global $DB;
        if ($courseid <= 0) {
            $courseid = (int) $this->getDataGenerator()->create_course()->id;
        }
        $record = (object) [
            'courseid' => $courseid,
            'classroomid' => $classroomid,
            'name' => $name,
            'teaching_language' => 'zh_tw',
            'delivery_mode' => 'onsite',
            'starttime' => $starttime,
            'endtime' => $starttime + 3600,
            'duration_hours' => 1,
            'num_desks' => 1,
            'persons_per_desk' => 1,
            'approval_mode' => session_manager::APPROVAL_MANUAL,
            'status' => session_manager::STATUS_OPEN,
            'auto_close_exempt' => 1,
            'session_kind' => $kind,
            'removed' => 0,
            'cancel_tcms_pending' => 0,
            'cancel_resources_pending' => 0,
            'cancel_notified' => 0,
            'timecreated' => 1,
            'timemodified' => 1,
            'createdby' => $createdby,
        ];
        if ($reservationid > 0) {
            $record->source_reservation_id = $reservationid;
        }
        return (int) $DB->insert_record('local_tm_course_sessions', $record);
    }

    /**
     * @param array<string,int> $extra
     */
    private function insert_enrol(int $sessionid, int $userid, int $status, array $extra): int {
        global $DB;
        $record = (object) [
            'sessionid' => $sessionid,
            'userid' => $userid,
            'status' => $status,
            'attended' => 0,
            'prereq_absence_hold' => (int) ($extra['prereq_absence_hold'] ?? 0),
            'diet_choice' => '',
            'timecreated' => 100,
            'timemodified' => 100,
            'sync_health' => 0,
            'batch_archived' => 0,
            'reservation_initial_enrol' => (int) ($extra['reservation_initial_enrol'] ?? 0),
        ];
        if (!empty($extra['placeholder_seq'])) {
            $record->placeholder_seq = (int) $extra['placeholder_seq'];
        }
        if (!empty($extra['batch_submittedby'])) {
            $record->batch_submittedby = (int) $extra['batch_submittedby'];
        }
        return (int) $DB->insert_record('local_tm_course_enrolments', $record);
    }
}
