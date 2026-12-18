<?php
$obj = AVideoPlugin::getObjectDataIfEnabled('MobileYPT');
$url = 'https://streamphp.com/mobile/qrcode/';
$url = addQueryStringParameter($url, 'site', $global['webSiteRootURL']);
$url = addQueryStringParameter($url, 'user', User::getUserName());
$url = addQueryStringParameter($url, 'pass', User::getUserPass());
$url = addQueryStringParameter($url, 'users_id', User::getId());
$url = addQueryStringParameter($url, 'isMobile', isMobile() ? 1 : 0);
$url = addQueryStringParameter($url, 'qrcode', 1);

foreach (MobileYPT::getAppDownloadParameters($obj) as $key => $value) {
    $url = addQueryStringParameter($url, $key, $value);
}
?>
<li>
    <hr>
    <strong class="text-danger hideIfCompressed">
        <i class="fas fa-mobile"></i>
        <?php echo __('Mobile'); ?>
    </strong>
</li>
<li>
    <a href="#" onclick="avideoModalIframeXSmall('<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>');return false;">
        <i class="fas fa-qrcode"></i>
        <span class="menuLabel">
            <?php echo __('Connect Mobile App'); ?>
        </span>
    </a>
</li>
