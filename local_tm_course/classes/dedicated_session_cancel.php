<?php
/**
 * Requester cancellation of one approved dedicated-class session.
 *
 * @package    local_tm_course
 */
namespace local_tm_course;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/reservation_application.php');
require_once(__DIR__ . '/tcms_sync_manager.php');
require_once(__DIR__ . '/attendance_manager.php');
require_once(__DIR__ . '/notification_helper.php');

class dedicated_session_cancel {

    /** @var callable|null Test double for the TCMS delete. Receives the session and returns ok/error. */
    public static $phpunit_tcms_delete = null;

    /** @var callable|null Test double for Moodle group and attendance cleanup. */
    public static $phpunit_resource_cleanup = null;

    /**
     * Empty string when this user may cancel the session. Otherwise a language string key.
     *
     * @param \stdClass|null $session
     * @param \stdClass|null $reservation
     */
    public static function refusal($session, $reservation, int $userid, int $learnercount, ?int $now = null): string {
        $now = $now ?? time();
        if (!$session || session_manager::is_room_closed_session($session)) {
            return 'session_cancel_not_dedicated';
        }
        if (session_manager::is_removed($session)) {
            return 'session_cancel_already';
        }
        $rid = (int) ($session->source_reservation_id ?? 0);
        if ($rid <= 0 || !$reservation || (int) $reservation->id !== $rid) {
            return 'session_cancel_not_dedicated';
        }
        if ($userid <= 0 || (int) $reservation->requesterid !== $userid) {
            return 'session_cancel_not_owner';
        }
        if ((int) $reservation->status !== reservation_application::STATUS_APPROVED) {
            return 'session_cancel_not_approved';
        }
        if (!empty($reservation->archived)) {
            return 'session_cancel_archived';
        }
        $kind = (string) ($session->session_kind ?? session_manager::SESSION_KIND_STANDARD);
        if ($kind !== session_manager::SESSION_KIND_STANDARD) {
            return 'session_cancel_not_dedicated';
        }
        if ((int) $session->starttime <= $now) {
            return 'session_cancel_started';
        }
        if ($learnercount > 0) {
            return 'session_cancel_has_learners';
        }
        return '';
    }

    public static function can_cancel($session, $reservation, int $userid, int $learnercount, ?int $now = null): bool {
        return self::refusal($session, $reservation, $userid, $learnercount, $now) === '';
    }

    /**
     * Values for the tracking page. Missing actor or reason stays empty.
     * Admin removal does not invent either one.
     *
     * @param \stdClass|null $session
     * @return array{removed:bool,actorid:int,removedat:int,reason:string}
     */
    public static function history($session): array {
        if (!$session || !session_manager::is_removed($session)) {
            return [
                'removed' => false,
                'actorid' => 0,
                'removedat' => 0,
                'reason' => '',
            ];
        }
        $actorid = (int) ($session->removedby ?? 0);
        $removedat = (int) ($session->removedat ?? 0);
        return [
            'removed' => true,
            'actorid' => $actorid > 0 ? $actorid : 0,
            'removedat' => $removedat > 0 ? $removedat : 0,
            'reason' => trim((string) ($session->removed_reason ?? '')),
        ];
    }

    /**
     * Cancel one session after checking the requester, schedule and current learners again.
     * Local rows commit before TCMS or Moodle resource cleanup.
     *
     * @param int $locktimeout Seconds to wait for the application and session locks.
     * @throws \moodle_exception
     */
    public static function cancel(int $sessionid, int $userid, string $reason, ?int $now = null, int $locktimeout = 10): void {
        global $DB;

        $now = $now ?? time();
        $reason = trim(clean_param($reason, PARAM_TEXT));
        if ($reason === '') {
            throw new \moodle_exception('session_cancel_reason_required', 'local_tm_course');
        }
        if (\core_text::strlen($reason) > 1000) {
            throw new \moodle_exception('session_cancel_reason_toolong', 'local_tm_course');
        }

        $preview = $DB->get_record('local_tm_course_sessions', ['id' => $sessionid], 'id, source_reservation_id', IGNORE_MISSING);
        $reservationid = $preview ? (int) ($preview->source_reservation_id ?? 0) : 0;
        if ($reservationid <= 0) {
            throw new \moodle_exception('session_cancel_not_dedicated', 'local_tm_course');
        }

        $reservationlock = session_manager::acquire_plugin_lock(
            session_manager::reservation_lock_name($reservationid),
            $locktimeout
        );
        try {
            $sessionlock = session_manager::acquire_plugin_lock(
                session_manager::session_lock_name($sessionid),
                $locktimeout
            );
            try {
                $transaction = $DB->start_delegated_transaction();
                try {
                    $session = $DB->get_record('local_tm_course_sessions', ['id' => $sessionid], '*', MUST_EXIST);
                    $reservation = $DB->get_record('local_tm_course_reservation', ['id' => $reservationid], '*', IGNORE_MISSING);
                    $learners = session_manager::count_current_learners($sessionid);
                    $code = self::refusal($session, $reservation, $userid, $learners, $now);
                    if ($code !== '') {
                        throw new \moodle_exception($code, 'local_tm_course');
                    }

                    $session->removed = 1;
                    $session->removedby = $userid;
                    $session->removedat = $now;
                    $session->removed_reason = $reason;
                    $session->cancel_tcms_pending = 1;
                    $session->cancel_resources_pending = 1;
                    $session->cancel_notified = 0;
                    $session->cancel_cleanup_error = null;
                    $session->timemodified = $now;
                    $DB->update_record('local_tm_course_sessions', $session);

                    $remaining = (int) $DB->count_records_select(
                        'local_tm_course_sessions',
                        'source_reservation_id = :rid AND COALESCE(removed, 0) = 0',
                        ['rid' => $reservationid]
                    );
                    if ($remaining === 0 && (int) $reservation->status === reservation_application::STATUS_APPROVED) {
                        $reservation->status = reservation_application::STATUS_CANCELLED;
                        $reservation->timemodified = $now;
                        $DB->update_record('local_tm_course_reservation', $reservation);
                    }
                    $transaction->allow_commit();
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                    throw $e;
                }
            } finally {
                $sessionlock->release();
            }
        } finally {
            $reservationlock->release();
        }

        try {
            $event = \local_tm_course\event\dedicated_session_cancelled::create([
                'objectid' => $sessionid,
                'context' => \context_system::instance(),
                'userid' => $userid,
                'other' => [
                    'reservationid' => $reservationid,
                    'reason' => $reason,
                ],
            ]);
            $event->trigger();
        } catch (\Throwable $e) {
            debugging('Dedicated session cancel event failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }

        try {
            self::complete_side_effects($sessionid);
        } catch (\Throwable $e) {
            $DB->set_field('local_tm_course_sessions', 'cancel_cleanup_error', $e->getMessage(), ['id' => $sessionid]);
            debugging('Dedicated session cancel cleanup failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Finish TCMS deletion, Moodle resource cleanup and the one approver notice.
     * Safe to call again. Does not notify twice and does not touch another session.
     */
    public static function complete_side_effects(int $sessionid): void {
        global $DB;
        if ($sessionid <= 0) {
            return;
        }
        $lock = session_manager::acquire_plugin_lock(session_manager::session_lock_name($sessionid));
        try {
            $session = $DB->get_record('local_tm_course_sessions', ['id' => $sessionid], '*', IGNORE_MISSING);
            if (!$session || empty($session->removed) || (int) ($session->removedby ?? 0) <= 0) {
                return;
            }
            $errors = [];
            if ((int) ($session->cancel_tcms_pending ?? 0) === 1) {
                $tcms = self::delete_tcms($session);
                if (!empty($tcms['ok'])) {
                    $DB->set_field('local_tm_course_sessions', 'cancel_tcms_pending', 0, ['id' => $sessionid]);
                } else {
                    $errors[] = 'TCMS: ' . (string) ($tcms['error'] ?? '');
                }
            }
            if ((int) ($session->cancel_resources_pending ?? 0) === 1) {
                $resources = self::cleanup_resources($session);
                if (!empty($resources['ok'])) {
                    $DB->set_field('local_tm_course_sessions', 'cancel_resources_pending', 0, ['id' => $sessionid]);
                } else {
                    $errors[] = 'Resources: ' . (string) ($resources['error'] ?? '');
                }
            }
            $errortext = trim(implode("\n", $errors));
            $DB->set_field(
                'local_tm_course_sessions',
                'cancel_cleanup_error',
                $errortext === '' ? null : $errortext,
                ['id' => $sessionid]
            );

            $notified = (int) $DB->get_field('local_tm_course_sessions', 'cancel_notified', ['id' => $sessionid]);
            if ($notified === 0) {
                // Claim the notice before sending. A crash after this flag is stored
                // cannot send a second copy. The send itself swallows a failed recipient.
                $DB->set_field('local_tm_course_sessions', 'cancel_notified', 1, ['id' => $sessionid]);
                try {
                    notification_helper::notify_dedicated_session_cancelled($sessionid);
                } catch (\Throwable $e) {
                    $DB->set_field('local_tm_course_sessions', 'cancel_notified', 0, ['id' => $sessionid]);
                    throw $e;
                }
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Retry cleanup and any unsent notice for requester-cancelled sessions only.
     *
     * @return int Number of sessions inspected.
     */
    public static function retry_pending(): int {
        global $DB;
        $ids = $DB->get_fieldset_sql(
            "SELECT id
               FROM {local_tm_course_sessions}
              WHERE COALESCE(removed, 0) = 1
                AND COALESCE(removedby, 0) > 0
                AND (COALESCE(cancel_tcms_pending, 0) = 1
                  OR COALESCE(cancel_resources_pending, 0) = 1
                  OR COALESCE(cancel_notified, 0) = 0)"
        );
        foreach ($ids as $id) {
            try {
                self::complete_side_effects((int) $id);
            } catch (\Throwable $e) {
                $DB->set_field(
                    'local_tm_course_sessions',
                    'cancel_cleanup_error',
                    $e->getMessage(),
                    ['id' => (int) $id]
                );
            }
        }
        return count($ids);
    }

    /**
     * @param \stdClass $session
     * @return array{ok:bool,error:string}
     */
    private static function delete_tcms(\stdClass $session): array {
        if (self::$phpunit_tcms_delete !== null) {
            $runner = self::$phpunit_tcms_delete;
            $result = $runner($session);
            return [
                'ok' => !empty($result['ok']),
                'error' => (string) ($result['error'] ?? ''),
            ];
        }
        try {
            return tcms_sync_manager::delete_remote_for_session_result($session);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @param \stdClass $session
     * @return array{ok:bool,error:string}
     */
    private static function cleanup_resources(\stdClass $session): array {
        if (self::$phpunit_resource_cleanup !== null) {
            $runner = self::$phpunit_resource_cleanup;
            $result = $runner($session);
            return [
                'ok' => !empty($result['ok']),
                'error' => (string) ($result['error'] ?? ''),
            ];
        }
        try {
            attendance_manager::cleanup_session_resources($session);
            return ['ok' => true, 'error' => ''];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
