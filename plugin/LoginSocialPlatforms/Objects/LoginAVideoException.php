<?php

/**
 * A login through the YPT Login broker that must not go on.
 * $reason is for the security log; getMessage() is the text shown to the user (already passed through __() by the caller).
 */
class LoginAVideoException extends Exception
{
    /** @var string */
    public $reason;

    public function __construct($reason, $userMessage = '')
    {
        $this->reason = (string) $reason;
        parent::__construct((string) $userMessage);
    }
}
