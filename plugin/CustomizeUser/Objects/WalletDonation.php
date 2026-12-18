<?php

class WalletDonation
{
    // Parse amounts in wallet units, including wallets configured without fractional units.
    public static function amount($raw)
    {
        if (!is_scalar($raw) || is_bool($raw) || !preg_match('/^\d+(?:\.\d+)?$/D', (string) $raw)) {
            return null;
        }
        $value = (float) $raw;
        $step = (string) YPTWallet::getStep();
        $places = str_contains($step, '.') ? strlen($step) - 2 : 0;
        if (!is_finite($value) || $value <= 0 || $value !== round($value, $places)) {
            return null;
        }
        return $value;
    }

    public static function selection($input, $owner, $customButtons)
    {
        if (!isset($input['buttonIndex'])) {
            $amount = self::amount($input['value'] ?? null);
            return $amount ? [$amount, new stdClass()] : false;
        }
        $index = $input['buttonIndex'];
        if (!$customButtons || !is_scalar($index) || !ctype_digit((string) $index)) {
            return false;
        }
        foreach (User::getDonationButtons($owner) ?: [] as $button) {
            if ((string) ($button->index ?? '') !== (string) $index) {
                continue;
            }
            $amount = self::amount($button->value ?? null);
            // A creator can change presets while the viewer has the dialog open.
            if (!$amount || (isset($input['expectedValue']) && self::amount($input['expectedValue']) !== $amount)) {
                return false;
            }
            return [$amount, clone $button];
        }
        return false;
    }

    public static function messageLimit()
    {
        $chat = AVideoPlugin::getDataObjectIfEnabled('Chat2');
        return max(1, (int) ($chat->charLimit ?? 255));
    }

    // The wallet's existing ledger serializes the transfer and records the request in one transaction.
    public static function transfer($wallet, $requestId, $from, $to, $amount, $description)
    {
        $transferred = false;
        $completed = $wallet->processPaymentOnce('wallet-donation', [$from . '-' . $requestId], $from,
            static function () use (&$transferred, $wallet, $from, $to, $amount, $description) {
                $transferred = (bool) $wallet->transferBalance($from, $to, $amount, $description);
                return $transferred;
            });
        if (!$completed) {
            throw new RuntimeException('Donation was not completed');
        }
        return $transferred;
    }
}
