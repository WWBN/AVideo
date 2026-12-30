<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/LiveLinks/Objects/LiveLinksTable.php';
header('Content-Type: application/json');

if(!User::isLogged()){
    die('{"data": []}');
}

$users_id = 0;
if(!User::isAdmin()){
    $users_id = User::getId();
}

$rows = LiveLinksTable::getAll($users_id);
foreach ($rows as $key => $value) {
    $rows[$key]['image'] = LiveLinks::getImagesPaths($value['id']);
    $rows[$key]['users_groups_ids'] = array_column($value['user_groups'], 'id');
    // addLiveLink.php converts the dates from the time zone of the user, so the form must show them in the same one
    $rows[$key]['start_date_local'] = convertFromDefaultTimezoneTimeToMyTimezone($value['start_date']);
    $rows[$key]['end_date_local'] = convertFromDefaultTimezoneTimeToMyTimezone($value['end_date']);
    $rows[$key]['identification'] = User::getNameIdentificationById($value['users_id']);
}

$data = new stdClass();
$data->data = $rows;
echo json_encode($data);
?>