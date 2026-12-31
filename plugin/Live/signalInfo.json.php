<?php
$closeSessionEarlyIncludeConfig = 1;
require_once __DIR__ . '/../../videos/configuration.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');

if (!User::isLogged()) {
    http_response_code(403);
    echo json_encode(['error' => true, 'active' => false]);
    exit;
}
_session_write_close();

function getLiveSignalInfo() {
    $inactive = ['error' => false, 'active' => false];
    $live = AVideoPlugin::loadPluginIfEnabled('Live');
    if (empty($live)) {
        return $inactive;
    }
    require_once __DIR__ . '/Objects/LiveTransmition.php';
    $settings = LiveTransmition::getSettingsByUser(User::getId());
    $key = $settings['key'] ?? null;
    if (!is_string($key) || $key === '') {
        return $inactive;
    }

    if (isset($_GET['index'])) {
        $index = $_GET['index'];
        if (!is_string($index) || !preg_match('/\A[0-9]{1,10}\z/', $index)) {
            return $inactive;
        }
        $indexedKey = $key . '-' . $index;
        if (Live::cleanUpKey($indexedKey) !== $key) {
            return $inactive;
        }
        $key = $indexedKey;
    }

    $serverId = (int) ($settings['live_servers_id'] ?? 0);
    $latest = LiveTransmitionHistory::getLatest($key);
    if (($latest['key'] ?? null) === $key) {
        $serverId = (int) ($latest['live_servers_id'] ?? $serverId);
    }
    $stats = json_decode(json_encode($live->getStatsObject($serverId)));
    $applications = $stats->server->application ?? [];
    foreach (is_array($applications) ? $applications : [$applications] as $application) {
        $streams = $application->live->stream ?? [];
        foreach (is_array($streams) ? $streams : [$streams] as $stream) {
            if (($stream->name ?? null) !== $key || !isset($stream->publishing)) {
                continue;
            }
            $video = $stream->meta->video ?? null;
            $values = [
                'bitrateKbps' => $stream->bw_in ?? null,
                'width' => $video->width ?? null,
                'height' => $video->height ?? null,
                'fps' => $video->frame_rate ?? null,
            ];
            $details = [];
            foreach ($values as $field => $value) {
                if ($value === null) {
                    continue;
                }
                if (!is_numeric($value) || !is_finite((float) $value) || $value < 0) {
                    return $inactive;
                }
                if ($field === 'bitrateKbps') {
                    $details[$field] = round((float) $value / 1000);
                } elseif ($field === 'fps') {
                    if ($value > 0) {
                        $details[$field] = round((float) $value, 2);
                    }
                } elseif ($value > 0) {
                    if ((float) (int) $value !== (float) $value) {
                        return $inactive;
                    }
                    $details[$field] = (int) $value;
                }
            }
            if (!isset($details['width'], $details['height'])) {
                unset($details['width'], $details['height']);
            }
            return $details ? ['error' => false, 'active' => true] + $details : $inactive;
        }
    }
    return $inactive;
}

try {
    echo json_encode(getLiveSignalInfo());
} catch (Throwable $th) {
    echo json_encode(['error' => false, 'active' => false]);
}
