<?php
/**
 * Sales system-role changes stay inside the configured lists.
 *
 * @package    local_tm_course
 * @category   test
 */
namespace local_tm_course;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/tm_course/classes/permissions_manager.php');

/**
 * @covers \local_tm_course\permissions_manager
 */
class sales_role_adjustment_test extends \advanced_testcase {

    public function test_overlapping_lists_are_rejected_and_protected_wins(): void {
        $result = permissions_manager::classify_sales_role_lists([2, 1, 2], [2, 9], [1, 2]);
        $this->assertSame([1, 2], $result['adjustable']);
        $this->assertSame([2, 9], $result['protected']);
        $this->assertSame([9], $result['unknown']);
        $this->assertSame([2], $result['conflict']);
        $this->assertSame([1], $result['effectiveadjustable']);
        $this->assertFalse($result['ok']);

        $clean = permissions_manager::classify_sales_role_lists([1], [2], [1, 2]);
        $this->assertTrue($clean['ok']);
        $this->assertSame([1], $clean['effectiveadjustable']);
    }

    public function test_save_blocks_conflict_and_keeps_the_previous_lists(): void {
        $this->resetAfterTest();
        $adjustable = $this->make_role('tmadjust');
        $protected = $this->make_role('tmprotect');
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');
        set_config('sales_protected_roleids', '', 'local_tm_course');

        $this->setAdminUser();
        $this->assert_error('sales_role_list_conflict', function() use ($adjustable, $protected) {
            permissions_manager::save_sales_role_lists([$adjustable, $protected], [$protected]);
        });
        $this->assertSame((string)$adjustable, (string)get_config('local_tm_course', 'sales_adjustable_roleids'));
        $this->assertSame('', (string)get_config('local_tm_course', 'sales_protected_roleids'));

        permissions_manager::save_sales_role_lists([$adjustable], [$protected]);
        $this->assertSame((string)$adjustable, (string)get_config('local_tm_course', 'sales_adjustable_roleids'));
        $this->assertSame((string)$protected, (string)get_config('local_tm_course', 'sales_protected_roleids'));
    }

    public function test_default_lists_allow_no_role_change(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $roleid = $this->make_role('tmclosed');

        $this->setUser($sales);
        $this->assertSame([], permissions_manager::filter_sales_editable_userids($sales->id, [$learner->id]));
        $this->assert_error('sales_role_not_allowed', function() use ($learner, $roleid) {
            permissions_manager::save_system_roles_from_editor($learner->id, [$roleid]);
        });
        $this->assertNotContains($roleid, permissions_manager::get_user_system_roleids($learner->id));
        $this->assertFalse(has_capability('moodle/role:assign', \context_system::instance(), $sales));
    }

    public function test_sales_changes_only_adjustable_roles_and_native_log_records_the_actor(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $other = $this->make_role('tmother');
        $context = \context_system::instance();
        role_assign($other, $learner->id, $context->id);
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');
        set_config('sales_protected_roleids', '', 'local_tm_course');

        $this->setUser($sales);
        $this->assertTrue(permissions_manager::user_can_batch_enrol($sales));
        $this->assertFalse(has_capability('moodle/role:assign', $context, $sales));

        $sink = $this->redirectEvents();
        permissions_manager::save_system_roles_from_editor($learner->id, [$adjustable]);
        $assigned = $this->role_events($sink, \core\event\role_assigned::class);
        $sink->close();

        $this->assertCount(1, $assigned);
        $this->assertSame((int)$sales->id, (int)$assigned[0]->userid);
        $this->assertSame((int)$learner->id, (int)$assigned[0]->relateduserid);
        $this->assertSame($adjustable, (int)$assigned[0]->objectid);
        $this->assertGreaterThan(0, (int)$assigned[0]->timecreated);
        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertContains($adjustable, $roles);
        $this->assertContains($other, $roles);

        $sink = $this->redirectEvents();
        permissions_manager::save_system_roles_from_editor($learner->id, []);
        $removed = $this->role_events($sink, \core\event\role_unassigned::class);
        $sink->close();

        $this->assertCount(1, $removed);
        $this->assertSame((int)$sales->id, (int)$removed[0]->userid);
        $this->assertSame((int)$learner->id, (int)$removed[0]->relateduserid);
        $this->assertSame($adjustable, (int)$removed[0]->objectid);
        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertNotContains($adjustable, $roles);
        $this->assertContains($other, $roles);
        $this->assertTrue(permissions_manager::user_can_batch_enrol($sales));
    }

    public function test_unauthorised_role_does_not_change_anything(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $other = $this->make_role('tmother');
        role_assign($adjustable, $learner->id, \context_system::instance()->id);
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');

        $this->setUser($sales);
        $sink = $this->redirectEvents();
        $this->assert_error('sales_role_not_allowed', function() use ($learner, $adjustable, $other) {
            permissions_manager::save_system_roles_from_editor($learner->id, [$adjustable, $other]);
        });
        $this->assertSame([], $this->role_events($sink, \core\event\role_assigned::class));
        $this->assertSame([], $this->role_events($sink, \core\event\role_unassigned::class));
        $sink->close();

        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertContains($adjustable, $roles);
        $this->assertNotContains($other, $roles);
    }

    public function test_sales_cannot_edit_self_site_admin_or_protected_user(): void {
        global $CFG;
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $siteadmin = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $protected = $this->make_role('tmprotect');
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');
        set_config('sales_protected_roleids', (string)$protected, 'local_tm_course');
        role_assign($protected, $learner->id, \context_system::instance()->id);
        $CFG->siteadmins = $CFG->siteadmins . ',' . $siteadmin->id;

        $this->setUser($sales);
        $this->assert_error('sales_role_self', function() use ($sales, $adjustable) {
            permissions_manager::save_system_roles_from_editor($sales->id, [$adjustable]);
        });
        $this->assert_error('sales_role_siteadmin', function() use ($siteadmin, $adjustable) {
            permissions_manager::save_system_roles_from_editor($siteadmin->id, [$adjustable]);
        });
        $this->assert_error('sales_role_protected_user', function() use ($learner, $adjustable) {
            permissions_manager::save_system_roles_from_editor($learner->id, [$adjustable]);
        });
        $this->assertNotContains($adjustable, permissions_manager::get_user_system_roleids($learner->id));
        $this->assertNotContains($adjustable, permissions_manager::get_user_system_roleids($siteadmin->id));
        $this->assertSame(
            [],
            permissions_manager::filter_sales_editable_userids($sales->id, [$sales->id, $siteadmin->id, $learner->id])
        );
    }

    public function test_protected_role_in_a_course_does_not_block_system_role_changes(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $protected = $this->make_role('tmprotect');
        $coursecontext = \context_course::instance($this->getDataGenerator()->create_course()->id);
        role_assign($protected, $learner->id, $coursecontext->id);
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');
        set_config('sales_protected_roleids', (string)$protected, 'local_tm_course');

        $this->setUser($sales);
        permissions_manager::save_system_roles_from_editor($learner->id, [$adjustable]);
        $this->assertContains($adjustable, permissions_manager::get_user_system_roleids($learner->id));
        $this->assertTrue($this->has_role_in_context($protected, $learner->id, $coursecontext->id));
        $this->assertFalse($this->has_role_in_context($adjustable, $learner->id, $coursecontext->id));
    }

    public function test_sales_keeps_only_one_adjustable_role(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $first = $this->make_role('tmadjusta');
        $second = $this->make_role('tmadjustb');
        $other = $this->make_role('tmother');
        $courserole = $this->make_role('tmcourse');
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        role_assign($other, $learner->id, \context_system::instance()->id);
        role_assign($courserole, $learner->id, $coursecontext->id);
        set_config('sales_adjustable_roleids', $first . ',' . $second, 'local_tm_course');

        $this->setUser($sales);
        $this->assert_error('sales_role_single', function() use ($learner, $first, $second) {
            permissions_manager::save_system_roles_from_editor($learner->id, [$first, $second]);
        });
        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertNotContains($first, $roles);
        $this->assertNotContains($second, $roles);
        $this->assertContains($other, $roles);

        permissions_manager::save_system_roles_from_editor($learner->id, [$first]);
        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertContains($first, $roles);
        $this->assertNotContains($second, $roles);
        $this->assertContains($other, $roles);
        $this->assertFalse($this->has_role_in_context($first, $learner->id, $coursecontext->id));
        $this->assertTrue($this->has_role_in_context($courserole, $learner->id, $coursecontext->id));

        $payload = permissions_manager::editor_role_payload($learner->id);
        $this->assertTrue($payload['singleselect']);
        $ids = array_map('intval', array_column($payload['roles'], 'id'));
        sort($ids);
        $expected = [$first, $second];
        sort($expected);
        $this->assertSame($expected, $ids);
        $assigned = [];
        foreach ($payload['roles'] as $role) {
            if (!empty($role['assigned'])) {
                $assigned[] = (int)$role['id'];
            }
        }
        $this->assertSame([$first], $assigned);

        permissions_manager::save_system_roles_from_editor($learner->id, [$second]);
        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertNotContains($first, $roles);
        $this->assertContains($second, $roles);
        $this->assertContains($other, $roles);
        $this->assertTrue($this->has_role_in_context($courserole, $learner->id, $coursecontext->id));

        permissions_manager::save_system_roles_from_editor($learner->id, []);
        $roles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertNotContains($first, $roles);
        $this->assertNotContains($second, $roles);
        $this->assertContains($other, $roles);
        $this->assertTrue($this->has_role_in_context($courserole, $learner->id, $coursecontext->id));
    }

    public function test_course_protected_role_does_not_hide_the_edit_entry(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $visible = $this->make_role('tmvisible');
        $protected = $this->make_role('tmhiddenprotect');
        $course = $this->getDataGenerator()->create_course();
        role_assign($visible, $learner->id, \context_system::instance()->id);
        role_assign($protected, $learner->id, \context_course::instance($course->id)->id);
        set_config('sales_adjustable_roleids', (string)$visible, 'local_tm_course');
        set_config('sales_protected_roleids', (string)$protected, 'local_tm_course');

        $systemroles = permissions_manager::get_user_system_roleids($learner->id);
        $this->assertContains($visible, $systemroles);
        $this->assertNotContains($protected, $systemroles);
        $this->assertSame(
            [$learner->id],
            permissions_manager::filter_sales_editable_userids($sales->id, [$learner->id])
        );
        $this->assertArrayNotHasKey($learner->id, permissions_manager::sales_edit_blocks($sales->id, [$learner->id]));
        $this->assertFalse(permissions_manager::user_has_sales_protected_role($learner->id));

        role_assign($protected, $learner->id, \context_system::instance()->id);
        $blocks = permissions_manager::sales_edit_blocks($sales->id, [$learner->id]);
        $this->assertSame('protected', $blocks[$learner->id]['code']);
        $this->assertTrue(permissions_manager::user_has_sales_protected_role($learner->id));
    }

    public function test_course_role_is_not_changed_when_system_roles_change(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $courserole = $this->make_role('tmcourse');
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        role_assign($courserole, $learner->id, $coursecontext->id);
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');

        $this->setUser($sales);
        permissions_manager::save_system_roles_from_editor($learner->id, [$adjustable]);

        $this->assertContains($adjustable, permissions_manager::get_user_system_roleids($learner->id));
        $this->assertTrue($this->has_role_in_context($courserole, $learner->id, $coursecontext->id));
        $this->assertFalse($this->has_role_in_context($adjustable, $learner->id, $coursecontext->id));
    }

    public function test_stored_list_conflict_keeps_the_protected_role_closed(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $shared = $this->make_role('tmshared');
        set_config('sales_adjustable_roleids', $adjustable . ',' . $shared, 'local_tm_course');
        set_config('sales_protected_roleids', (string)$shared, 'local_tm_course');

        $this->setUser($sales);
        $payload = permissions_manager::editor_role_payload($learner->id);
        $ids = array_map('intval', array_column($payload['roles'], 'id'));
        sort($ids);
        $this->assertSame([$adjustable], $ids);
        $this->assertFalse($payload['locked']);
        $this->assertTrue($payload['requireconfirm']);

        $this->assert_error('sales_role_not_allowed', function() use ($learner, $shared) {
            permissions_manager::save_system_roles_from_editor($learner->id, [$shared]);
        });
        $this->assertNotContains($shared, permissions_manager::get_user_system_roleids($learner->id));
    }

    public function test_payload_locks_protected_users_and_hides_other_roles(): void {
        global $CFG;
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $siteadmin = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $other = $this->make_role('tmother');
        role_assign($adjustable, $learner->id, \context_system::instance()->id);
        role_assign($other, $learner->id, \context_system::instance()->id);
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');
        $CFG->siteadmins = $CFG->siteadmins . ',' . $siteadmin->id;

        $this->setUser($sales);
        $payload = permissions_manager::editor_role_payload($learner->id);
        $this->assertSame([$adjustable], array_map('intval', array_column($payload['roles'], 'id')));
        $this->assertTrue($payload['roles'][0]['assigned']);
        $this->assertFalse($payload['locked']);

        $locked = permissions_manager::editor_role_payload($siteadmin->id);
        $this->assertTrue($locked['locked']);
        $this->assertSame([], $locked['roles']);

        $self = permissions_manager::editor_role_payload($sales->id);
        $this->assertTrue($self['locked']);
        $this->assertSame([], $self['roles']);
    }

    public function test_site_admin_editor_is_not_limited_by_the_sales_lists(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $learner = $this->getDataGenerator()->create_user();
        $adjustable = $this->make_role('tmadjust');
        $adminrole = $this->make_role('tmadminonly');
        set_config('sales_adjustable_roleids', (string)$adjustable, 'local_tm_course');

        $this->setUser($sales);
        $this->assert_error('nopermissions', function() use ($learner, $adminrole) {
            permissions_manager::set_user_system_roles($learner->id, [$adminrole]);
        });
        $this->assertNotContains($adminrole, permissions_manager::get_user_system_roleids($learner->id));

        $this->setAdminUser();
        permissions_manager::save_system_roles_from_editor($learner->id, [$adminrole]);
        $this->assertContains($adminrole, permissions_manager::get_user_system_roleids($learner->id));
        $adminpayload = permissions_manager::editor_role_payload($learner->id);
        $this->assertFalse($adminpayload['requireconfirm']);
        $this->assertFalse($adminpayload['locked']);
    }

    public function test_user_without_batch_enrol_cannot_use_the_editor_api(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $learner = $this->getDataGenerator()->create_user();
        $roleid = $this->make_role('tmadjust');
        set_config('sales_adjustable_roleids', (string)$roleid, 'local_tm_course');

        $this->setUser($user);
        $this->assertFalse(permissions_manager::user_can_batch_enrol($user));
        $this->assert_error('sales_role_forbidden', function() use ($learner) {
            permissions_manager::editor_role_payload($learner->id);
        });
        $this->assert_error('sales_role_forbidden', function() use ($learner, $roleid) {
            permissions_manager::save_system_roles_from_editor($learner->id, [$roleid]);
        });
        $this->assertNotContains($roleid, permissions_manager::get_user_system_roleids($learner->id));
    }

    public function test_sales_without_manage_cannot_save_the_role_lists(): void {
        $this->resetAfterTest();
        $sales = $this->make_sales();
        $roleid = $this->make_role('tmadjust');
        $this->setUser($sales);
        $this->assert_error('sales_role_forbidden', function() use ($roleid) {
            permissions_manager::save_sales_role_lists([$roleid], []);
        });
        $this->assertSame('', (string)get_config('local_tm_course', 'sales_adjustable_roleids'));
        $this->assertTrue(permissions_manager::user_can_batch_enrol($sales));
    }

    private function make_role(string $shortname): int {
        $roleid = (int)$this->getDataGenerator()->create_role([
            'shortname' => $shortname,
            'name' => $shortname,
        ]);
        set_role_contextlevels($roleid, [CONTEXT_SYSTEM, CONTEXT_COURSE]);
        return $roleid;
    }

    private function make_sales(): \stdClass {
        $sales = $this->getDataGenerator()->create_user();
        $roleid = $this->make_role('tmsales' . $sales->id);
        $context = \context_system::instance();
        assign_capability('local/tm_course:batchenrol', CAP_ALLOW, $roleid, $context->id, true);
        role_assign($roleid, $sales->id, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        return $sales;
    }

    private function assert_error(string $errorcode, callable $callback): void {
        try {
            $callback();
            $this->fail('Expected moodle_exception ' . $errorcode);
        } catch (\moodle_exception $exception) {
            $this->assertSame($errorcode, $exception->errorcode);
        }
    }

    /**
     * @param \phpunit_event_sink $sink
     * @return \core\event\base[]
     */
    private function role_events(\phpunit_event_sink $sink, string $class): array {
        $events = [];
        foreach ($sink->get_events() as $event) {
            if ($event instanceof $class) {
                $events[] = $event;
            }
        }
        return $events;
    }

    private function has_role_in_context(int $roleid, int $userid, int $contextid): bool {
        global $DB;
        return $DB->record_exists('role_assignments', [
            'roleid' => $roleid,
            'userid' => $userid,
            'contextid' => $contextid,
        ]);
    }
}
