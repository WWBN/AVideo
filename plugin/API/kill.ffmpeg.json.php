<?php
$configFile = __DIR__.'/../../videos/configuration.php';
require_once $configFile;
header('Content-Type: application/json');

if(!User::isAdmin()){
    forbiddenPage('Must be admin');
}
// autoCSRFGuard() skips every /plugin/api/ file, and the remote server runs kill -9 on this PID, so a page
// visited by a logged-in admin could kill processes on the FFmpeg server (GHSA-f9pg-xxfp-ffvp). Same-site
// requests, AVideo apps and callers that sent their own user/pass (loginFromRequest()) still pass.
// SECURITY REVIEW (2026-11-28): residual headerless GET CSRF through an unconfigured same-host proxy
// still passes the helper's loopback exemption. DO NOT FIX that exemption per the maintainer's explicit
// compatibility decision; GHSA-f9pg-xxfp-ffvp remains release-blocked for this path.
forbidIfIsUntrustedRequest('kill.ffmpeg.json.php');

$pid = intval($_REQUEST['pid']);

if(empty($pid)){
    forbiddenPage('PID is invalid');
}

$obj = killFFMPEGRemote($pid);

die(json_encode($obj));
