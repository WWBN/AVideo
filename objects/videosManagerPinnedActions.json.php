<?php

/**
 * Pins/unpins one "More options" action of the videos manager for the logged-in account, or restores the default
 * (no pinned actions). Presentation only: see objects/VideoManagerPinnedActions.php. The account is always the
 * session's; users_id only tells which account the page was opened for, so a page left open across a logout/login
 * never changes another person's choice.
 */
require_once '../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/VideoManagerPinnedActions.php';
header('Content-Type: application/json');

if (!User::isLogged()) {
    forbiddenPage('Login required');
}
// The same rule that opens the videos manager (view/managerVideos.php).
if (!User::canUpload(true)) {
    forbiddenPage('You can not manage videos');
}
forbidIfNotPost();
forbidIfInvalidToken();

$response = ['error' => true, 'msg' => '', 'actions' => [], 'limitReached' => false];

try {
    if (intval($_POST['users_id'] ?? 0) !== intval(User::getId())) {
        $response['msg'] = __('Your session changed. Reload the page.');
        $response['sessionChanged'] = true;
    } else {
        $operation = is_string($_POST['operation'] ?? null) ? $_POST['operation'] : '';
        $key = is_string($_POST['pinKey'] ?? null) ? $_POST['pinKey'] : '';
        $response = VideoManagerPinnedActions::update(User::getId(), $operation, $key);
    }
} catch (\Throwable $th) {
    _error_log('videosManagerPinnedActions: ' . $th->getMessage(), AVideoLog::$ERROR);
    $response['msg'] = __('Your pinned actions could not be saved. Please try again.');
}

echo json_encode($response);
