<?php


/*
 * $users_id="" or 0 means send messages to all users
 * $users_id="-1" means send to no one
 */

 function sendSocketMessage($msg, $callbackJSFunction = "", $users_id = "-1", $send_to_uri_pattern = "", $try = 0)
 {
     if (AVideoPlugin::isEnabledByName('YPTSocket')) {
         if (!is_string($msg)) {
             $msg = json_encode($msg);
         }
         try {
             $obj = YPTSocket::send($msg, $callbackJSFunction, $users_id, $send_to_uri_pattern);
             //_error_log("sendSocketMessage YPTSocket::send ");
         } catch (Exception $exc) {
             if ($try < 3) {
                 sleep(1);
                 _error_log("sendSocketMessage try agaion [$try]" . $exc->getMessage());
                 $obj = sendSocketMessage($msg, $callbackJSFunction, $users_id, $send_to_uri_pattern, $try + 1);
             } else {
                 $obj = new stdClass();
                 $obj->error = true;
                 $obj->msg = $exc->getMessage();
             }
         }
         if ($obj->error && !empty($obj->msg)) {
             _error_log("sendSocketMessage " . $obj->msg);
         }
         return $obj;
     }
     return false;
 }

 function sendSocketMessageToUsers_id($msg, $users_id, $callbackJSFunction = "")
 {
     if (empty($users_id)) {
         return false;
     }
     _error_log("sendSocketMessageToUsers_id start " . json_encode($users_id));
     if (!is_array($users_id)) {
         $users_id = [$users_id];
     }

     $resp = [];
     foreach ($users_id as $value) {
         $resp[] = sendSocketMessage($msg, $callbackJSFunction, $value);
     }

     return $resp;
 }

 function sendSocketErrorMessageToUsers_id($msg, $users_id, $callbackJSFunction = "avideoResponse")
 {
     $newMessage = new stdClass();
     $newMessage->error = true;
     $newMessage->msg = $msg;
     return sendSocketMessageToUsers_id($newMessage, $users_id, $callbackJSFunction);
 }

 function sendSocketSuccessMessageToUsers_id($msg, $users_id, $callbackJSFunction = "avideoResponse")
 {
     $newMessage = new stdClass();
     $newMessage->error = false;
     $newMessage->msg = $msg;
     return sendSocketMessageToUsers_id($newMessage, $users_id, $callbackJSFunction);
 }

 function sendSocketMessageToAll($msg, $callbackJSFunction = "", $send_to_uri_pattern = "")
 {
     // LiveUsers 5.7 passes its entire HTTP response here, including several copies of the live key.
     if ($callbackJSFunction === 'socketLiveUsersBeat') {
         $id = getSocketLivePublicId($msg->key ?? '');
         if ($id === '') {
             return false;
         }
         $msg = ['socket_id' => $id, 'live_servers_id' => intval($msg->live_servers_id), 'total' => intval($msg->total)];
     }
     return sendSocketMessage($msg, $callbackJSFunction, "", $send_to_uri_pattern);
 }

 function sendSocketMessageToNone($msg, $callbackJSFunction = "")
 {
     return sendSocketMessage($msg, $callbackJSFunction, -1);
 }

function getSocketConnectionLabel()
{
    $html = '<span class="socketStatus">
            <span class="socket_icon socket_loading_icon">
                <i class="fas fa-sync fa-spin"></i>
            </span>
            <span class="socket_icon socket_not_loading socket_disconnected_icon">
                <span class="fa-stack">
                    <i class="fas fa-slash fa-stack-1x"></i>
                    <i class="fas fa-plug fa-stack-1x"></i>
                </span> ' . __('Disconnected') . '
            </span>
            <span class="socket_icon socket_not_loading socket_connected_icon">
                <span class="fa-stack">
                    <i class="fas fa-plug fa-stack-1x"></i>
                </span>  ' . __('Connected') . '
                <span class="total_users_online" style="margin-left: 10px;"><i class="fas fa-spinner fa-spin"></i></span>
            </span>
        </span>';
    return $html;
}

function getSocketVideoClassName($videos_id)
{
    return 'total_on_videos_id_' . $videos_id;
}

function getSocketLiveClassName($key, $live_servers_id)
{
    return 'total_on_live_' . $key . '_' . intval($live_servers_id);
}

/**
 * Socket counters reach every client, anonymous ones included, and the transmission key alone is enough to build the
 * live HLS URL (GHSA-g47w-frrc-8xr7). Broadcast counters use this HMAC of the key with the server secret instead; it
 * goes into the socket token (live_key.socket_id) so the socket server never needs the secret. '' disables the counter.
 */
function getSocketLivePublicId($key)
{
    global $global;
    if (empty($key) || !is_string($key)) {
        return '';
    }
    if (!class_exists('Live_restreams') && file_exists($global['systemRootPath'] . 'plugin/Live/Objects/Live_restreams.php')) {
        require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_restreams.php';
    }
    if (!class_exists('Live_restreams') || !method_exists('Live_restreams', 'signRestreamTokenData')) {
        return '';
    }
    return Live_restreams::signRestreamTokenData('socketLiveCounter', $key);
}

/** Counter class used by socket broadcasts; pages carry it next to getSocketLiveClassName() (old socket servers). */
function getSocketLivePublicClassName($key, $live_servers_id)
{
    $publicId = getSocketLivePublicId($key);
    if (empty($publicId)) {
        return '';
    }
    return 'total_on_live_' . $publicId . '_' . intval($live_servers_id);
}

/** Same name as getSocketLivePublicClassName() from a socket server "<key>_<live_servers_id>" index. */
function getSocketLivePublicClassNameFromKeyServersId($live_key_servers_id)
{
    $pos = strrpos((string) $live_key_servers_id, '_');
    if ($pos === false) {
        return '';
    }
    return getSocketLivePublicClassName(substr($live_key_servers_id, 0, $pos), substr($live_key_servers_id, $pos + 1));
}

/** Adds the public class to the "watching now" element only; the views_on_ total-views label keeps the raw class. */
function addSocketLivePublicClassToLabels($html, $key, $live_servers_id)
{
    if (empty($html) || !is_string($html)) {
        return $html;
    }
    $class = getSocketLiveClassName($key, $live_servers_id);
    $publicClass = getSocketLivePublicClassName($key, $live_servers_id);
    if ($publicClass === '' || $publicClass === $class) {
        return $html;
    }
    // Keep the original views_on_ selector for menuRight and the non-socket beat.
    $views = 'class="views_on_' . $class . ' liveUsersViews"';
    $reference = substr($publicClass, strlen('total_on_live_'));
    $html = str_replace($views . '>', $views . ' data-live-views="' . $reference . '">', $html);
    return str_replace('total_on ' . $class . ' liveUsersOnline', 'total_on ' . $class . ' ' . $publicClass . ' liveUsersOnline', $html);
}

/** Adds live_key.socket_id (see getSocketLivePublicId()) to a socket token live_key, overwriting any client value. */
function addSocketLivePublicIdToLiveKey($live_key)
{
    if (!is_array($live_key) && !is_object($live_key)) {
        return $live_key;
    }
    $live_key = (array) $live_key;
    unset($live_key['socket_id']);
    if (isset($live_key['key'])) {
        // Distinguish an unavailable signer from a legacy Streamer that never sent this field.
        $live_key['socket_id'] = getSocketLivePublicId($live_key['key']);
    }
    return $live_key;
}

function getSocketLiveLinksClassName($live_links_id)
{
    return 'total_on_live_links_id_' . $live_links_id;
}
