<?php

global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';
$global['showChannelPhotoOnVideoItem'] = 1;
$global['showChannelNameOnVideoItem'] = 1;
header('Content-Type: application/json');
session_write_close();
$canAdminUsers = canAdminUsers();
$affiliationFields = null;
// DataTables sends -1 for "All". Only the users manager may use the filtered total as its page size.
$showAll = !isset($_REQUEST['rowCount']) && intval($_GET['length'] ?? 0) === -1 && Permissions::canAdminUsers();
// Normalize before defaulting: getCurrentPage()/getRowCount() already understand both the legacy
// Bootgrid current/rowCount POST convention and the DataTables start/length GET convention. Forcing
// $_POST['current']=1 / $_REQUEST['rowCount']=10 here BEFORE that normalization ran meant every
// DataTables request (which never sends fields literally named current/rowCount) always saw these
// hardcoded defaults instead of the real requested page/length - page 2 kept re-fetching page 1, and
// picking 25/50/All silently stayed at 10. Normalize first, then these become genuine fallbacks.
$_POST['current'] = getCurrentPage();
$_REQUEST['rowCount'] = getRowCount(10);
// Cap rowCount for callers without user-search permissions to prevent
// bulk harvesting of the full account list in a single request.
if (!canSearchUsers()) {
    $_REQUEST['rowCount'] = min($_REQUEST['rowCount'], 100);
}
// The users manager sends the status in the URL; Layout::getUserAutocomplete() posts it.
$status = $_GET['status'] ?? $_POST['status'] ?? '';
if (!empty($_REQUEST['users_id'])) {
    //echo __LINE__, PHP_EOL;
    $requestedId = $_REQUEST['users_id'];
    // Only admins/search-capable users, or a logged-in user fetching their own
    // record, may use this path. Without this gate the endpoint is a sequential-ID
    // existence oracle: unauthenticated callers can enumerate every account by ID.
    if (!canSearchUsers() && (!User::isLogged() || $requestedId !== User::getId())) {
        header('HTTP/1.1 403 Forbidden');
        echo json_encode(['error' => 'forbidden', 'current' => 1, 'rowCount' => 0, 'total' => 0, 'rows' => []]);
        exit;
    }
    $user = User::getUserFromID($requestedId);
    if (!empty($user)) {
        $users = [$user];
        $total = 1;
    } else {
        $users = [];
        $total = 0;
    }
} else if (empty($_REQUEST['user_groups_id'])) {
    //echo __LINE__, PHP_EOL;
    $isAdmin = null;
    $isCompany = null;
    $canUpload = null;
    $ignoreAdmin = canSearchUsers() ? true : false;
    if (isset($_REQUEST['isAdmin'])) {
        $isAdmin = 1;
    }
    if (isset($_REQUEST['isCompany'])) {
        $isCompany = intval($_REQUEST['isCompany']);
        if (!$canAdminUsers || !empty($_POST['affiliation'])) {
            if (User::isACompany()) {
                $isCompany = 0;
            } else {
                $isCompany = 1;
            }
            // Do NOT set $ignoreAdmin = true for anonymous callers: that would let them bypass
            // the admin-only guard inside User::getAllUsers() by submitting isCompany=0/1.
            // The affiliation lookup (Affiliations tab) is the only exception: a signed-in
            // account may list the other side when user affiliation is enabled. The rows are
            // reduced to public profile fields below, only active accounts are listed, and
            // e-mail/username are not searchable, so the lookup is not an e-mail oracle.
            $customizeUser = AVideoPlugin::getObjectDataIfEnabled('CustomizeUser');
            // The tab also requests these filters for users with general search permission.
            if ((!$ignoreAdmin || !empty($_POST['affiliation'])) && User::isLogged() && !empty($customizeUser) && !empty($customizeUser->enableAffiliation)) {
                $ignoreAdmin = true;
                $affiliationFields = ['name', 'channelName'];
                $status = 'a';
                $isAdmin = null;
                // getAllUsers() takes the sort column from the request; a caller-chosen
                // column (email, password...) would leak its ordering, so force the name.
                $_POST['sort'] = ['name' => 'ASC'];
            }
        }
    }
    if (isset($_REQUEST['canUpload'])) {
        $canUpload = intval($_REQUEST['canUpload']);
    }
    // The total must count the same search fields as the rows, or the grid pagination is wrong.
    $searchFields = $affiliationFields ?? ['name', 'email', 'user', 'channelName', 'about'];
    $total = User::getTotalUsers($ignoreAdmin, $status, $isAdmin, $isCompany, null, $searchFields);
    if ($showAll && $affiliationFields === null) {
        $_REQUEST['rowCount'] = max(1, $total);
    }
    $users = User::getAllUsers($ignoreAdmin, $searchFields, $status, $isAdmin, $isCompany);
} else {
    //echo __LINE__, PHP_EOL;
    $searchFields = ['name', 'email', 'user', 'channelName', 'about'];
    $total = User::getTotalUsersFromUsergroup($_REQUEST['user_groups_id'], canSearchUsers() ? true : false, $status, $searchFields);
    if ($showAll) {
        $_REQUEST['rowCount'] = max(1, $total);
    }
    $users = User::getAllUsersFromUsergroup($_REQUEST['user_groups_id'], canSearchUsers() ? true : false, $searchFields, $status);
}
//var_dump($user);exit;
//echo examineJSONError($users);exit;
if (empty($users)) {
    $json = '[]';
    // A reload can keep the current page after its last matching user was edited.
    if (!is_array($users)) {
        $total = 0;
    }
} else {
    foreach ($users as $key => $value) {
        if (!$canAdminUsers || $affiliationFields !== null) {
            $u = [];
            $u['id'] = $value['id'];
            //$u['user'] = $user['user'];
            $u['identification'] = $value['identification'];
            $u['photo'] = $value['photo'];
            $u['background'] = $value['background'];
            $u['status'] = $value['status'];
        }else{
            $u = $value;
            // Defense-in-depth: the admin grid renders values via innerHTML
            // (bootgrid). $value is the raw DB row, which bypasses the sanitizing
            // User::getPhone() getter, so neutralize any stored markup here to
            // cover rows saved before setPhone() was hardened. Prevents stored XSS.
            if (isset($u['phone'])) {
                $u['phone'] = strip_tags($u['phone']);
            }
        }
        if(!empty($u['usageInBytes'])){
            $u['usageTxt'] = humanFileSize($u['usageInBytes']);
        }else{
            $u['usageInBytes'] = 0;
            $u['usageTxt'] = '0 bytes';
        }
        if(empty($u['creator'])){
            $u['creator'] = Video::getCreatorHTML($u['id'], '', true, true);
        }
        if(empty($u['photo'])){
            $u['photo'] = User::getPhoto($u['id']);
        }
        $users[$key] = $u;
    }

    $json = _json_encode($users);
}
//var_dump($users, $json);

echo '{  "current": ' . $_POST['current'] . ',"rowCount": ' . $_REQUEST['rowCount'] . ', "total": ' . $total . ', "rows":' . $json . '}';
