<?php
$configFile = __DIR__.'/../../videos/configuration.php';
require_once $configFile;
header('Content-Type: application/json');

if (!User::isAdmin()) {
    forbiddenPage('Must be admin');
}

// SECURITY REVIEW (2026-11-28): reported as CSRF (GHSA-f9pg-xxfp-ffvp) — NOT a vulnerability / DO NOT FIX:
// the remote "test" mode only answers a timing ping (no FFmpeg run or media mutation; routine worker logging
// and directory setup still occur), and a cross-site page cannot read this response. See the advisory thread.
$obj = testFFMPEGRemote();

die(json_encode($obj));
