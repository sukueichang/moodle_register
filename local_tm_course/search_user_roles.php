<?php
/**
 * JSON API: load/save system roles from the search page.
 *
 * Site administrators keep the existing editor. Users who may batch-enrol can
 * change only the roles configured for sales, and only for users the backend allows.
 *
 * @package    local_tm_course
 */
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');

use local_tm_course\permissions_manager;

require_login();
require_sesskey();

header('Content-Type: application/json; charset=utf-8');

if (!is_siteadmin() && !permissions_manager::user_can_batch_enrol()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => get_string('sales_role_forbidden', 'local_tm_course')]);
    die;
}

$action = required_param('action', PARAM_ALPHA);
$userid = required_param('userid', PARAM_INT);

if ($action === 'load') {
    try {
        echo json_encode(permissions_manager::editor_role_payload($userid));
    } catch (\moodle_exception $e) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    die;
}

if ($action === 'save') {
    $roleids = optional_param_array('roleids', [], PARAM_INT);
    try {
        permissions_manager::save_system_roles_from_editor($userid, $roleids);
        $display = permissions_manager::get_users_system_role_shortnames([$userid]);
        echo json_encode([
            'ok' => true,
            'displayroles' => $display[$userid] ?? '',
        ]);
    } catch (\moodle_exception $e) {
        $code = $e->errorcode === 'sales_role_forbidden' ? 403 : 400;
        http_response_code($code);
        echo json_encode([
            'ok' => false,
            'error' => $e->getMessage(),
        ]);
    }
    die;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'invalidaction']);
