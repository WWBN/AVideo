<?php

/**
 * Sends the socket live ON/OFF event of one transmission whose status was changed by the reconciliation with the
 * live server statistics (a lost on_publish_done, a restarted live server), see Live::notifyHistoryStatusFromStats().
 * Command line only: php notifyHistoryStatus.php <live_transmitions_history_id> <1 = live, 0 = finished>
 */
require_once dirname(__FILE__) . '/../../videos/configuration.php';
if (!isCommandLineInterface()) {
    die('Command Line only');
}
_session_write_close();

$liveTransmitionHistory_id = intval(@$argv[1]);
$isLive = !empty($argv[2]);
if (empty($liveTransmitionHistory_id)) {
    die('Missing live_transmitions_history_id');
}
_error_log("Live::notifyHistoryStatus history id={$liveTransmitionHistory_id} isLive=" . json_encode($isLive));
Live::sendHistoryStatusSocketNotification($liveTransmitionHistory_id, $isLive);
