<?php
require_once '../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/captcha.php';
require_once __DIR__ . '/Objects/WalletDonation.php';
_session_write_close();
header('Content-Type: application/json');
header('Cache-Control: private, no-store');

forbidIfNotPost();
forbidIfIsUntrustedRequest('Wallet donation', false);
if (!User::isLogged()) {
    forbiddenPage('Login required to donate', true);
}

$cu = AVideoPlugin::getDataObjectIfEnabled('CustomizeUser');
$wallet = AVideoPlugin::loadPluginIfEnabled('YPTWallet');
if (!$wallet || empty($cu->allowWalletDirectTransferDonation)) {
    forbiddenPage('Wallet donations are unavailable', true);
}
$sender = (int) User::getId();
// A live stream can stay open much longer than the page's five-minute token.
// This read-only request never selects a recipient or attempts a transfer.
if (($_POST['prepare'] ?? '') === '1') {
    $balance = $wallet->getBalance($sender);
    die(json_encode(['error' => false, 'walletBalance' => $balance, 'balanceLabel' => YPTWallet::formatCurrency($balance),
        'globalToken' => getToken(300), 'donationId' => bin2hex(random_bytes(16))]));
}
forbidIfInvalidToken();
if (empty($cu->disableCaptchaOnWalletDirectTransferDonation) &&
    (!is_string($_POST['captcha'] ?? null) || !Captcha::validation($_POST['captcha']))) {
    die(json_encode(['error' => true, 'msg' => __('Invalid captcha')]));
}

$videos_id = filter_var($_POST['videos_id'] ?? 0, FILTER_VALIDATE_INT);
$users_id = filter_var($_POST['users_id'] ?? 0, FILTER_VALIDATE_INT);
$history = filter_var($_POST['live_transmitions_history_id'] ?? 0, FILTER_VALIDATE_INT);
$requestId = $_POST['donationId'] ?? bin2hex(random_bytes(16));
$message = $_POST['message'] ?? '';
if ($videos_id === false || $users_id === false || $history === false || min($videos_id, $users_id, $history) < 0
    || !is_string($requestId) || !preg_match('/^[a-f0-9]{32}$/D', $requestId)
    || !is_string($message) || mb_strlen($message) > WalletDonation::messageLimit()) {
    die(json_encode(['error' => true, 'msg' => __('Invalid donation details')]));
}

if ($videos_id) {
    $video = new Video('', '', $videos_id);
    $owner = (int) $video->getUsers_id();
    if (!$video->getFilename() || ($users_id && $users_id !== $owner)) {
        die(json_encode(['error' => true, 'msg' => __('Video unavailable')]));
    }
    $history = 0;
} else {
    $owner = $users_id;
}
if (!$owner || !User::idExists($owner)) {
    die(json_encode(['error' => true, 'msg' => __('User not found')]));
}
if ($owner === $sender) {
    die(json_encode(['error' => true, 'msg' => __('You can only donate to other channels.')]));
}
$chat = AVideoPlugin::loadPluginIfEnabled('Chat2');
if ($chat && method_exists($chat, 'canReadRoom') && !$chat->canReadRoom($owner, $history)) {
    forbiddenPage('Chat room unavailable', true);
}

$selection = WalletDonation::selection($_POST, $owner, !empty($cu->UsersCanCustomizeWalletDirectTransferDonation));
if (!$selection) {
    die(json_encode(['error' => true, 'msg' => __('Check the amount or reload the page to update the donation options.')]));
}
[$value, $extra] = $selection;
$extra->superChat = $value;
$extra->message = $message;
if (!$videos_id) {
    $extra->live_transmitions_history_id = $history;
}

$description = 'Donation from ' . User::getNameIdentification() . ($videos_id ? " to video ($videos_id)" : " to Live for " . User::getNameIdentificationById($owner))
    . ' message: ' . xss_esc($message);
try {
    $transferred = WalletDonation::transfer($wallet, $requestId, $sender, $owner, $value, $description);
} catch (Throwable $error) {
    _error_log('Wallet donation transaction failed', AVideoLog::$ERROR);
    $msg = $value > (float) $wallet->getBalance($sender) ? __('Insufficient wallet balance')
        : __('Could not complete your donation. Check your wallet balance.');
    die(json_encode(['error' => true, 'msg' => $msg]));
}

// Dispatch only after commit and only for the first delivery. A failed notification must never invite another payment.
if ($transferred) {
    try {
        AVideoPlugin::afterDonation($sender, $value, $videos_id, $videos_id ? 0 : $owner, $extra);
    } catch (Throwable $error) {
        _error_log('Wallet donation completed but notification failed', AVideoLog::$ERROR);
    }
}
$balance = $wallet->getBalance($sender);
echo json_encode(['error' => false, 'msg' => '', 'duplicate' => !$transferred,
    'extraParameters' => $extra, 'walletBalance' => $balance, 'balanceLabel' => YPTWallet::formatCurrency($balance),
    'amountLabel' => YPTWallet::formatCurrency($value)]);
