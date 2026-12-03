<?php
/**
 * Grading sync writes and completion notices only when stored state changes.
 *
 * @package    local_tm_course
 * @category   test
 */
namespace local_tm_course;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/tm_course/classes/grading_request_manager.php');

/**
 * @covers \local_tm_course\grading_request_manager
 */
class grading_sync_decision_test extends \advanced_testcase {

    public function test_unchanged_completed_request_does_not_write_or_notify(): void {
        $decision = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_COMPLETED,
            0,
            true,
            [grading_request_manager::ITEM_GRADED],
            [grading_request_manager::ITEM_GRADED],
            5
        );
        $this->assertFalse($decision['write']);
        $this->assertFalse($decision['notifycompleted']);
        $this->assertFalse($decision['settimecompleted']);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, $decision['status']);
    }

    public function test_unchanged_open_request_does_not_write(): void {
        $decision = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_IN_PROGRESS,
            0,
            true,
            [grading_request_manager::ITEM_GRADED, grading_request_manager::ITEM_PENDING],
            [grading_request_manager::ITEM_GRADED, grading_request_manager::ITEM_PENDING],
            5
        );
        $this->assertFalse($decision['write']);
        $this->assertFalse($decision['notifycompleted']);
        $this->assertSame(grading_request_manager::STATUS_IN_PROGRESS, $decision['status']);
    }

    public function test_first_completion_writes_time_and_notifies(): void {
        $decision = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_IN_PROGRESS,
            0,
            true,
            [grading_request_manager::ITEM_PENDING],
            [grading_request_manager::ITEM_GRADED],
            5
        );
        $this->assertTrue($decision['write']);
        $this->assertTrue($decision['notifycompleted']);
        $this->assertTrue($decision['settimecompleted']);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, $decision['status']);
    }

    public function test_partial_progress_updates_without_completion_notice(): void {
        $decision = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_ASSIGNED,
            0,
            true,
            [grading_request_manager::ITEM_PENDING, grading_request_manager::ITEM_PENDING],
            [grading_request_manager::ITEM_GRADED, grading_request_manager::ITEM_PENDING],
            5
        );
        $this->assertTrue($decision['write']);
        $this->assertFalse($decision['notifycompleted']);
        $this->assertFalse($decision['settimecompleted']);
        $this->assertSame(grading_request_manager::STATUS_IN_PROGRESS, $decision['status']);
    }

    public function test_deleted_activity_on_completed_request_does_not_notify_or_reset_completion(): void {
        $decision = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_COMPLETED,
            0,
            false,
            [grading_request_manager::ITEM_GRADED],
            [grading_request_manager::ITEM_GRADED],
            5
        );
        $this->assertTrue($decision['write']);
        $this->assertFalse($decision['notifycompleted']);
        $this->assertFalse($decision['settimecompleted']);
        $this->assertSame(1, $decision['activitygone']);
        $this->assertSame([grading_request_manager::ITEM_MISSING], $decision['itemstatuses']);
    }

    public function test_deleted_activity_on_open_request_completes_once(): void {
        $decision = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_ASSIGNED,
            0,
            false,
            [grading_request_manager::ITEM_PENDING],
            [grading_request_manager::ITEM_PENDING],
            5
        );
        $this->assertTrue($decision['write']);
        $this->assertTrue($decision['notifycompleted']);
        $this->assertTrue($decision['settimecompleted']);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, $decision['status']);
    }

    public function test_regrade_after_new_pending_attempt_notifies_again(): void {
        $reopened = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_COMPLETED,
            0,
            true,
            [grading_request_manager::ITEM_GRADED],
            [grading_request_manager::ITEM_PENDING],
            5
        );
        $this->assertTrue($reopened['write']);
        $this->assertFalse($reopened['notifycompleted']);
        $this->assertFalse($reopened['settimecompleted']);
        $this->assertSame(grading_request_manager::STATUS_ASSIGNED, $reopened['status']);

        $again = grading_request_manager::sync_decision(
            $reopened['status'],
            0,
            true,
            [grading_request_manager::ITEM_PENDING],
            [grading_request_manager::ITEM_GRADED],
            5
        );
        $this->assertTrue($again['notifycompleted']);
        $this->assertTrue($again['settimecompleted']);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, $again['status']);
    }

    public function test_rejected_and_frozen_requests_are_not_rewritten(): void {
        $rejected = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_REJECTED,
            0,
            true,
            [grading_request_manager::ITEM_PENDING],
            [grading_request_manager::ITEM_GRADED],
            0
        );
        $this->assertFalse($rejected['write']);
        $this->assertSame(grading_request_manager::STATUS_REJECTED, $rejected['status']);

        $frozen = grading_request_manager::sync_decision(
            grading_request_manager::STATUS_COMPLETED,
            1,
            false,
            [grading_request_manager::ITEM_MISSING],
            [grading_request_manager::ITEM_GRADED],
            0
        );
        $this->assertFalse($frozen['write']);
        $this->assertFalse($frozen['notifycompleted']);
        $this->assertSame([grading_request_manager::ITEM_MISSING], $frozen['itemstatuses']);
    }

    public function test_sync_request_skips_unchanged_completed_assignment(): void {
        $this->resetAfterTest(true);
        $fixture = $this->graded_assignment_request(grading_request_manager::STATUS_COMPLETED, grading_request_manager::ITEM_GRADED);
        $sink = $this->redirectEmails();

        $this->assertFalse(grading_request_manager::sync_request($fixture['requestid']));
        $after = $this->request_row($fixture['requestid']);
        $this->assertSame(222, (int)$after->timemodified);
        $this->assertSame(111, (int)$after->timecompleted);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, (int)$after->status);
        $this->assertSame(grading_request_manager::ITEM_GRADED, (int)$this->item_row($fixture['itemid'])->itemstatus);
        $this->assertSame(222, (int)$this->item_row($fixture['itemid'])->timemodified);
        $this->assertCount(0, $sink->get_messages());

        $this->assertFalse(grading_request_manager::sync_request($fixture['requestid']));
        $second = $this->request_row($fixture['requestid']);
        $this->assertSame(222, (int)$second->timemodified);
        $this->assertSame(111, (int)$second->timecompleted);
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_sync_request_completes_once_then_stays_quiet(): void {
        $this->resetAfterTest(true);
        $fixture = $this->graded_assignment_request(grading_request_manager::STATUS_IN_PROGRESS, grading_request_manager::ITEM_PENDING);
        $sink = $this->redirectEmails();

        $this->assertTrue(grading_request_manager::sync_request($fixture['requestid']));
        $done = $this->request_row($fixture['requestid']);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, (int)$done->status);
        $this->assertGreaterThan(222, (int)$done->timemodified);
        $this->assertGreaterThan(111, (int)$done->timecompleted);
        $this->assertSame(grading_request_manager::ITEM_GRADED, (int)$this->item_row($fixture['itemid'])->itemstatus);
        $this->assertCount(1, $sink->get_messages());
        $completedat = (int)$done->timecompleted;
        $modifiedat = (int)$done->timemodified;

        $this->assertFalse(grading_request_manager::sync_request($fixture['requestid']));
        $again = $this->request_row($fixture['requestid']);
        $this->assertSame($modifiedat, (int)$again->timemodified);
        $this->assertSame($completedat, (int)$again->timecompleted);
        $this->assertCount(1, $sink->get_messages());
    }

    public function test_sync_request_deleted_activity_keeps_original_completion_time(): void {
        $this->resetAfterTest(true);
        $requester = $this->getDataGenerator()->create_user();
        $learner = $this->getDataGenerator()->create_user();
        $requestid = $this->insert_request(0, 0, 'assign', (int)$requester->id, grading_request_manager::STATUS_COMPLETED, 0, 111, 222);
        $itemid = $this->insert_item($requestid, (int)$learner->id, grading_request_manager::ITEM_GRADED, 222);
        $sink = $this->redirectEmails();

        $this->assertFalse(grading_request_manager::sync_request($requestid));
        $after = $this->request_row($requestid);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, (int)$after->status);
        $this->assertSame(1, (int)$after->activitygone);
        $this->assertSame(111, (int)$after->timecompleted);
        $this->assertGreaterThan(222, (int)$after->timemodified);
        $this->assertSame(grading_request_manager::ITEM_MISSING, (int)$this->item_row($itemid)->itemstatus);
        $this->assertCount(0, $sink->get_messages());
        $modifiedat = (int)$after->timemodified;

        $this->assertFalse(grading_request_manager::sync_request($requestid));
        $frozen = $this->request_row($requestid);
        $this->assertSame($modifiedat, (int)$frozen->timemodified);
        $this->assertSame(111, (int)$frozen->timecompleted);
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_sync_request_quiz_recompletion_after_new_ungraded_attempt(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', [
            'course' => $course->id,
            'grade' => 100,
            'sumgrades' => 10,
        ]);
        $learner = $this->getDataGenerator()->create_user();
        $requester = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $this->insert_finished_attempt((int)$quiz->id, (int)$learner->id, $context->id, 1, 8);
        $requestid = $this->insert_request(
            (int)$course->id,
            (int)$cm->id,
            'quiz',
            (int)$requester->id,
            grading_request_manager::STATUS_COMPLETED,
            9,
            111,
            222
        );
        $itemid = $this->insert_item($requestid, (int)$learner->id, grading_request_manager::ITEM_GRADED, 222);
        $sink = $this->redirectEmails();

        $this->assertFalse(grading_request_manager::sync_request($requestid));
        $this->assertSame(222, (int)$this->request_row($requestid)->timemodified);
        $this->assertCount(0, $sink->get_messages());

        $this->insert_finished_attempt((int)$quiz->id, (int)$learner->id, $context->id, 2, null);
        $this->assertFalse(grading_request_manager::sync_request($requestid));
        $reopened = $this->request_row($requestid);
        $this->assertSame(grading_request_manager::STATUS_ASSIGNED, (int)$reopened->status);
        $this->assertSame(111, (int)$reopened->timecompleted);
        $this->assertGreaterThan(222, (int)$reopened->timemodified);
        $this->assertSame(grading_request_manager::ITEM_PENDING, (int)$this->item_row($itemid)->itemstatus);
        $this->assertCount(0, $sink->get_messages());

        global $DB;
        $DB->set_field_select(
            'quiz_attempts',
            'sumgrades',
            6,
            'quiz = :quiz AND userid = :userid AND attempt = 2',
            ['quiz' => (int)$quiz->id, 'userid' => (int)$learner->id]
        );
        $this->assertTrue(grading_request_manager::sync_request($requestid));
        $redone = $this->request_row($requestid);
        $this->assertSame(grading_request_manager::STATUS_COMPLETED, (int)$redone->status);
        $this->assertGreaterThan(111, (int)$redone->timecompleted);
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * @return array{requestid:int,itemid:int}
     */
    private function graded_assignment_request(int $status, int $itemstatus): array {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $learner = $this->getDataGenerator()->create_user();
        $requester = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_instance('assign', $assign->id, $course->id, false, MUST_EXIST);
        $DB->insert_record('assign_submission', (object) [
            'assignment' => (int)$assign->id,
            'userid' => (int)$learner->id,
            'timecreated' => 100,
            'timemodified' => 100,
            'status' => 'submitted',
            'groupid' => 0,
            'attemptnumber' => 0,
            'latest' => 1,
        ]);
        $DB->insert_record('assign_grades', (object) [
            'assignment' => (int)$assign->id,
            'userid' => (int)$learner->id,
            'timecreated' => 100,
            'timemodified' => 100,
            'grader' => (int)$teacher->id,
            'grade' => 80,
            'attemptnumber' => 0,
        ]);
        require_once($GLOBALS['CFG']->libdir . '/gradelib.php');
        $gradeitem = \grade_item::fetch([
            'courseid' => (int)$course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => (int)$assign->id,
            'itemnumber' => 0,
        ]);
        $this->assertNotFalse($gradeitem);
        $grade = new \grade_grade([
            'itemid' => (int)$gradeitem->id,
            'userid' => (int)$learner->id,
            'rawgrade' => 80,
            'finalgrade' => 80,
            'rawgrademax' => $gradeitem->grademax,
            'rawgrademin' => $gradeitem->grademin,
        ], false);
        $grade->insert('local_tm_course');
        $courseitem = \grade_item::fetch_course_item((int)$course->id);
        $courseitem->needsupdate = 0;
        $courseitem->update();
        $requestid = $this->insert_request(
            (int)$course->id,
            (int)$cm->id,
            'assign',
            (int)$requester->id,
            $status,
            (int)$teacher->id,
            111,
            222
        );
        $itemid = $this->insert_item($requestid, (int)$learner->id, $itemstatus, 222);
        return ['requestid' => $requestid, 'itemid' => $itemid];
    }

    private function insert_finished_attempt(int $quizid, int $userid, int $contextid, int $attempt, $sumgrades): void {
        global $DB;
        $usageid = $DB->insert_record('question_usages', (object) [
            'contextid' => $contextid,
            'component' => 'mod_quiz',
            'preferredbehaviour' => 'deferredfeedback',
        ]);
        $DB->insert_record('quiz_attempts', (object) [
            'quiz' => $quizid,
            'userid' => $userid,
            'attempt' => $attempt,
            'uniqueid' => $usageid,
            'layout' => '0',
            'currentpage' => 0,
            'preview' => 0,
            'state' => 'finished',
            'timestart' => 1000 + $attempt,
            'timefinish' => 1100 + $attempt,
            'timemodified' => 1100 + $attempt,
            'timemodifiedoffline' => 0,
            'timecheckstate' => null,
            'sumgrades' => $sumgrades,
        ]);
    }

    private function insert_request(
        int $courseid,
        int $cmid,
        string $modname,
        int $requesterid,
        int $status,
        int $assigneeid,
        int $timecompleted,
        int $timemodified
    ): int {
        global $DB;
        $record = (object) [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'modname' => $modname,
            'requesterid' => $requesterid,
            'assigneeid' => $assigneeid,
            'timeassigned' => $assigneeid > 0 ? 100 : 0,
            'status' => $status,
            'activitygone' => 0,
            'timecreated' => 50,
            'timemodified' => $timemodified,
            'timecompleted' => $timecompleted,
            'overdue_sent_assign' => 0,
        ];
        return (int)$DB->insert_record('local_tm_course_grreq', $record);
    }

    private function insert_item(int $requestid, int $userid, int $itemstatus, int $timemodified): int {
        global $DB;
        return (int)$DB->insert_record('local_tm_course_gritem', (object) [
            'requestid' => $requestid,
            'userid' => $userid,
            'itemstatus' => $itemstatus,
            'timemodified' => $timemodified,
        ]);
    }

    private function request_row(int $requestid): \stdClass {
        global $DB;
        return $DB->get_record('local_tm_course_grreq', ['id' => $requestid], '*', MUST_EXIST);
    }

    private function item_row(int $itemid): \stdClass {
        global $DB;
        return $DB->get_record('local_tm_course_gritem', ['id' => $itemid], '*', MUST_EXIST);
    }
}
