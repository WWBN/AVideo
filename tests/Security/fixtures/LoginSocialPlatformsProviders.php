<?php

// Loaded only in isolated provider tests.
class ObjectYPT
{
    public static $url;
    public static $options;
    public static $entry;
    public static $response;
    public static $requests = 0;

    public static function getCacheGlobal($name, $lifetime)
    {
        // ObjectYPT and Cache can return decoded objects, including the nested provider entries.
        return is_object(self::$entry) ? self::$entry : json_encode(self::$entry);
    }

    public static function setCacheGlobal($name, $value)
    {
        self::$entry = json_decode($value, true);
    }
}

function getSelfUserAgent()
{
    return 'test';
}

function url_get_contents($url, $context = '')
{
    ObjectYPT::$options = is_resource($context) ? stream_context_get_options($context)['http'] : [];
    ObjectYPT::$url = $url;
    ObjectYPT::$requests++;
    if (is_array(ObjectYPT::$response)) {
        return array_shift(ObjectYPT::$response);
    }
    return ObjectYPT::$response;
}

function shouldVerifySSLCertificates($verify)
{
    return $verify;
}
