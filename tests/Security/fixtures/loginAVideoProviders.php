<?php

// Loaded only in the isolated provider-cache test.
class ObjectYPT
{
    public static $entry;
    public static $response;
    public static $requests = 0;

    public static function getCacheGlobal($name, $lifetime)
    {
        return json_encode(self::$entry);
    }

    public static function setCacheGlobal($name, $value)
    {
        self::$entry = json_decode($value, true);
    }
}

function url_get_contents($url)
{
    ObjectYPT::$requests++;
    return ObjectYPT::$response;
}

function shouldVerifySSLCertificates($verify)
{
    return $verify;
}
