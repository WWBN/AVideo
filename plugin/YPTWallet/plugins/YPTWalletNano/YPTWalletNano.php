<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/YPTWallet/YPTWalletPlugin.php';

/**
 * Wallet top-ups paid in Nano (XNO), straight to the site's own Nano account.
 *
 * There is no processor and no key on the server: the plugin only reads the ledger through a
 * Nano node's RPC. Nano transfers carry no memo, so each top-up asks for its own exact amount:
 * the price in XNO rounded up to 0.001, plus a tag of 0.000001..0.000999 XNO that no other
 * recent quote uses. Six decimals can be typed by hand and sent from an exchange, not only
 * scanned. A top-up is credited when the node reports a confirmed send of exactly that amount
 * to the site's account, once per send block hash (YPTWallet::processPaymentOnce).
 *
 * A quote is a wallet_log row of type "nanoQuote" with value 0 (so history, totals and the
 * admin's pending list never show it), status "pending", the raw amount in `information` and
 * the details in `json_data`.
 */
class YPTWalletNano extends YPTWalletPlugin
{
    const QUOTE_TYPE = 'nanoQuote';
    const DEFAULT_RPC = 'https://rainstorm.city/api';
    /** A payment for a quote is matched for this long, even after the page stopped showing it. */
    const MATCH_SECONDS = 604800;
    /** A node's clock may differ from ours by this much. */
    const CLOCK_SKEW_SECONDS = 120;
    /** Receivable blocks read at once; a full page means the scan was cut short. */
    const RECEIVABLE_LIMIT = 1000;
    /** History is read in pages of this size, at most this many pages back. */
    const HISTORY_PAGE = 200;
    const HISTORY_MAX_PAGES = 25;
    /** Held while a quote's amount is chosen and saved, so two quotes never get the same one. */
    const QUOTE_LOCK = 'YPTWalletNano_quote';
    const RATE_URLS = [
        'https://latest.currency-api.pages.dev/v1/currencies/%s.min.json',
        'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/%s.min.json',
    ];

    public function getAprovalButton()
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/YPTWallet/plugins/YPTWalletNano/confirmButton.php';
    }

    // No getRecurrentAprovalButton(): a Nano payment cannot be charged again automatically.

    public function getEmptyDataObject()
    {
        $obj = new stdClass();
        $obj->NanoReceivingAccount = '';
        $obj->NanoRPCURL = self::DEFAULT_RPC;
        $obj->NanoQuoteMinutes = 30;
        // Added to the XNO price of a top-up (the wallet credit stays the same), for the site's
        // conversion fees and small price moves between payment and sale. 0 = no margin.
        $obj->NanoMarginPercent = 0;
        return $obj;
    }

    public static function settings()
    {
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        return [
            'account' => self::normalizeAddress((string) ($obj->NanoReceivingAccount ?? '')),
            'rpc' => self::rpcUrl($obj->NanoRPCURL ?? ''),
            'minutes' => max(5, intval($obj->NanoQuoteMinutes ?? 30)),
            'margin' => self::margin($obj->NanoMarginPercent ?? 0),
            'currency' => strtoupper((string) ($obj->currency ?? 'USD')),
        ];
    }

    /**
     * The configured node URL, or the default one when advanced configurations are disabled
     * (an admin there must not be able to point server-side requests at another host).
     */
    public static function rpcUrl($configured)
    {
        if (function_exists('isAdvancedConfigurationsDisabled') && isAdvancedConfigurationsDisabled()) {
            return self::DEFAULT_RPC;
        }
        return trim((string) $configured) ?: self::DEFAULT_RPC;
    }

    /** The admin's margin as a percentage from 0 to 100; anything else counts as 0. */
    public static function margin($percent)
    {
        $percent = is_numeric($percent) ? floatval($percent) : 0;
        return ($percent > 0 && $percent <= 100) ? round($percent, 2) : 0;
    }

    /** XNO asked for a top-up: the converted price plus the margin, before rounding and the tag. */
    public static function priceXno($value, $rate, $margin)
    {
        return floatval($value) * floatval($rate) * (1 + self::margin($margin) / 100);
    }

    /** nano_ (or legacy xrb_) address in canonical form, or null. The checksum is the node's to verify. */
    public static function normalizeAddress($address)
    {
        if (!preg_match('/^(?:nano|xrb)_([13][13456789abcdefghijkmnopqrstuwxyz]{59})$/', trim((string) $address), $m)) {
            return null;
        }
        return 'nano_' . $m[1];
    }

    /** $xno rounded up to 0.001 XNO plus the tag in millionths, as a raw string (1 XNO = 10^30 raw). */
    public static function quoteRaw($xno, $tag)
    {
        $tag = intval($tag);
        if ($tag < 1 || $tag > 999) {
            throw new InvalidArgumentException('Nano amount tag out of range');
        }
        $milli = max(1, (int) ceil(round(floatval($xno) * 1000, 6)));
        return (string) ($milli * 1000 + $tag) . str_repeat('0', 24);
    }

    public static function rawToXno($raw)
    {
        $raw = str_pad(ltrim((string) $raw, '0'), 31, '0', STR_PAD_LEFT);
        $fraction = rtrim(substr($raw, -30), '0');
        return substr($raw, 0, -30) . ($fraction === '' ? '' : '.' . $fraction);
    }

    public static function paymentURI($account, $raw)
    {
        return "nano:{$account}?amount={$raw}";
    }

    /** One RPC call; throws on a transport or node error, which means "unknown", never "unpaid". */
    public static function rpc($action, array $params, $rpcUrl = null)
    {
        $url = $rpcUrl ?: self::settings()['rpc'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['action' => $action] + $params),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $json = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($json)) {
            throw new RuntimeException("Nano node did not answer {$action} (HTTP {$status})");
        }
        if (isset($json['error'])) {
            // An account that was never opened has no history yet; its first payments are still receivable.
            if ($action === 'account_history' && $json['error'] === 'Account not found') {
                return ['history' => []];
            }
            throw new RuntimeException("Nano node: {$json['error']}");
        }
        return $json;
    }

    /** XNO per one unit of $currency, from the fawazahmed0 currency-api (two mirrors). */
    public static function rate($currency)
    {
        $c = strtolower($currency);
        foreach (self::RATE_URLS as $pattern) {
            $ch = curl_init(sprintf($pattern, rawurlencode($c)));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10]);
            $body = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $json = ($status === 200 && is_string($body)) ? json_decode($body, true) : null;
            $rate = floatval($json[$c]['xno'] ?? 0);
            if ($rate > 0) {
                return $rate;
            }
        }
        throw new RuntimeException('No XNO rate for ' . strtoupper($currency));
    }

    /**
     * The hash of a confirmed send of exactly $raw to $account made between $notBefore and
     * $notAfter (Unix seconds), or null. $rpc(action, params) answers like a node; tests pass a fake.
     * A scan the node cut short throws: "unknown", never "unpaid".
     */
    public static function findPayment($account, $raw, $notBefore, callable $rpc, $notAfter = PHP_INT_MAX)
    {
        $candidates = [];
        // Not yet pocketed. `threshold` also returns larger amounts, so a full page may have left
        // the payment out.
        $receivable = $rpc('receivable', ['account' => $account, 'threshold' => $raw, 'source' => 'true', 'count' => (string) self::RECEIVABLE_LIMIT]);
        $waiting = is_array($receivable['blocks'] ?? null) ? $receivable['blocks'] : [];
        if (count($waiting) >= self::RECEIVABLE_LIMIT) {
            throw new RuntimeException('Nano node: ' . self::RECEIVABLE_LIMIT . ' or more receivable blocks, pocket them in the wallet');
        }
        foreach ($waiting as $hash => $info) {
            if (($info['amount'] ?? null) === $raw) {
                $candidates[strtoupper($hash)] = true;
            }
        }
        // Already pocketed: the account's blocks, newest first, back to the quote. A receive
        // comes after its send, so older blocks cannot hold the payment.
        $head = null;
        for ($page = 0; ; $page++) {
            if ($page === self::HISTORY_MAX_PAGES) {
                throw new RuntimeException('Nano node: more than ' . (self::HISTORY_MAX_PAGES * self::HISTORY_PAGE) . ' blocks since the quote');
            }
            $params = ['account' => $account, 'count' => (string) self::HISTORY_PAGE, 'raw' => 'true'];
            if ($head !== null) {
                $params['head'] = $head;
            }
            $answer = $rpc('account_history', $params);
            $history = is_array($answer['history'] ?? null) ? $answer['history'] : [];
            foreach ($history as $entry) {
                $type = $entry['subtype'] ?? ($entry['type'] ?? '');
                if (($type === 'receive' || $type === 'open') && ($entry['amount'] ?? null) === $raw && !empty($entry['link'])) {
                    // `link` is the send block this receive pocketed.
                    $candidates[strtoupper($entry['link'])] = true;
                }
            }
            $oldest = end($history);
            if (empty($answer['previous']) || !is_array($oldest) || intval($oldest['local_timestamp'] ?? 0) < $notBefore) {
                break;
            }
            $head = (string) $answer['previous'];
        }
        $hashes = array_values(array_filter(array_keys($candidates), function ($h) {
            return preg_match('/^[0-9A-F]{64}$/', $h) === 1;
        }));
        if (empty($hashes)) {
            return null;
        }
        $info = $rpc('blocks_info', ['hashes' => $hashes, 'json_block' => 'true', 'include_not_found' => 'true']);
        foreach ($hashes as $hash) {
            $block = $info['blocks'][$hash] ?? null;
            if (is_array($block)
                && ($block['confirmed'] ?? '') === 'true'
                && ($block['subtype'] ?? '') === 'send'
                && ($block['amount'] ?? '') === $raw
                && self::normalizeAddress($block['contents']['link_as_account'] ?? '') === $account
                && intval($block['local_timestamp'] ?? 0) >= $notBefore
                && intval($block['local_timestamp'] ?? 0) <= $notAfter) {
                return $hash;
            }
        }
        return null;
    }

    /** $xno as an amount no quote of the last week asks for, or null when every tag for it is taken. */
    public static function freeAmount($xno)
    {
        $used = [];
        $res = sqlDAL::readSql(
            "SELECT information FROM wallet_log WHERE type = ? AND created >= ?",
            'ss',
            [self::QUOTE_TYPE, date('Y-m-d H:i:s', time() - self::MATCH_SECONDS - 86400)],
            true
        );
        if (!$res) {
            throw new RuntimeException('Cannot read Nano quotes');
        }
        foreach (sqlDAL::fetchAllAssoc($res) as $row) {
            $used[(string) $row['information']] = true;
        }
        sqlDAL::close($res);
        $tags = range(1, 999);
        shuffle($tags);
        foreach ($tags as $tag) {
            $raw = self::quoteRaw($xno, $tag);
            if (!isset($used[$raw])) {
                return $raw;
            }
        }
        return null;
    }

    /** Creates a quote for a top-up of $value (wallet currency) and returns its wallet_log id. */
    public static function createQuote($users_id, $value)
    {
        $settings = self::settings();
        if (empty($settings['account'])) {
            throw new RuntimeException(__('Nano payments are not configured'));
        }
        // Format is checked locally; the checksum only a node (or a blake2b library) can verify.
        $valid = static::rpc('validate_account_number', ['account' => $settings['account']], $settings['rpc']);
        if (($valid['valid'] ?? '') !== '1') {
            throw new RuntimeException(__('The Nano receiving account is not valid. Please tell the site administrator.'));
        }
        $value = round(floatval($value), 2);
        if ($value <= 0) {
            throw new RuntimeException(__('Invalid amount'));
        }
        $xno = self::priceXno($value, static::rate($settings['currency']), $settings['margin']);
        $wallet = AVideoPlugin::loadPlugin('YPTWallet')->getOrCreateWallet($users_id);
        if (empty($wallet->getId())) {
            throw new RuntimeException('Cannot read the wallet');
        }
        // The amount is free only until a quote is saved with it: choose and save under one lock.
        if (!self::lock()) {
            throw new RuntimeException(__('Too many Nano payments are open right now. Please try again later.'));
        }
        try {
            $raw = self::freeAmount($xno);
            if ($raw === null) {
                throw new RuntimeException(__('Too many Nano payments are open right now. Please try again later.'));
            }
            $id = WalletLog::addLog($wallet->getId(), 0, $wallet->getBalance(), 'Nano (XNO) top-up quote', json_encode([
                'account' => $settings['account'],
                'raw' => $raw,
                'value' => $value,
                'currency' => $settings['currency'],
                'margin' => $settings['margin'],
                'created' => time(),
            ]), 'pending', self::QUOTE_TYPE, $raw);
        } finally {
            self::unlock();
        }
        if (empty($id)) {
            throw new RuntimeException('Cannot save the Nano quote');
        }
        return $id;
    }

    private static function lock()
    {
        $res = sqlDAL::readSql('SELECT GET_LOCK(?, 10) AS l', 's', [self::QUOTE_LOCK], true);
        if (!$res) {
            return false;
        }
        $row = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        return intval($row['l'] ?? 0) === 1;
    }

    private static function unlock()
    {
        $res = sqlDAL::readSql('SELECT RELEASE_LOCK(?) AS l', 's', [self::QUOTE_LOCK], true);
        if ($res) {
            sqlDAL::close($res);
        }
    }

    /**
     * What a quote of $value (site currency) adds to the wallet, as addBalance() will credit it:
     * with a virtual currency, the converted amount and the price it was bought for.
     */
    public static function creditLabel($value)
    {
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        if (empty($obj->virtual_currency_enable)) {
            return YPTWallet::formatCurrency($value);
        }
        return YPTWallet::formatCurrency(YPTWallet::exchange($value)) . ' (' . YPTWallet::formatCurrency($value, false, true) . ')';
    }

    /** The user's own quote, or null. */
    public static function getQuote($id, $users_id)
    {
        $res = sqlDAL::readSql(
            "SELECT l.* FROM wallet_log l JOIN wallet w ON w.id = l.wallet_id WHERE l.id = ? AND w.users_id = ? AND l.type = ? LIMIT 1",
            'iis',
            [intval($id), intval($users_id), self::QUOTE_TYPE],
            true
        );
        if (!$res) {
            return null;
        }
        $row = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        return self::decode($row);
    }

    /**
     * All of the user's quotes still waiting for a payment, newest first. A quote leaves this list
     * once it is paid or, a week after it was made, canceled by check().
     */
    public static function openQuotes($users_id)
    {
        $res = sqlDAL::readSql(
            "SELECT l.* FROM wallet_log l JOIN wallet w ON w.id = l.wallet_id WHERE w.users_id = ? AND l.type = ? AND l.status = 'pending' ORDER BY l.id DESC",
            'is',
            [intval($users_id), self::QUOTE_TYPE],
            true
        );
        if (!$res) {
            return [];
        }
        $rows = array_filter(array_map([__CLASS__, 'decode'], sqlDAL::fetchAllAssoc($res)));
        sqlDAL::close($res);
        return array_values($rows);
    }

    private static function decode($row)
    {
        if (empty($row)) {
            return null;
        }
        $data = json_decode((string) $row['json_data'], true);
        if (!is_array($data) || empty($data['raw']) || empty($data['account'])) {
            return null;
        }
        return [
            'id' => intval($row['id']),
            'status' => $row['status'],
            'account' => $data['account'],
            'raw' => (string) $data['raw'],
            'xno' => self::rawToXno($data['raw']),
            'uri' => self::paymentURI($data['account'], $data['raw']),
            'value' => floatval($data['value']),
            'currency' => (string) $data['currency'],
            'margin' => floatval($data['margin'] ?? 0),
            'created' => intval($data['created']),
            'hash' => $data['hash'] ?? null,
        ];
    }

    /**
     * Looks for the quote's payment and credits the wallet once if it arrived.
     * Returns the quote's status: 'paid', 'waiting', 'expired' (shown no longer, still matched)
     * or 'canceled' (too old to match).
     */
    public static function check(array $quote, $users_id, $rpc = null)
    {
        if ($quote['status'] === 'success') {
            return 'paid';
        }
        if ($quote['status'] === 'canceled') {
            return 'canceled';
        }
        $rpc = $rpc ?: function ($action, $params) {
            return static::rpc($action, $params);
        };
        // The amount can be given to a new quote once this one is past its matching window, so a
        // send made after the window belongs to that quote, not to this one.
        $hash = self::findPayment($quote['account'], $quote['raw'], $quote['created'] - self::CLOCK_SKEW_SECONDS, $rpc,
            $quote['created'] + self::MATCH_SECONDS + self::CLOCK_SKEW_SECONDS);
        if ($hash === null) {
            if (time() > $quote['created'] + self::MATCH_SECONDS) {
                self::setQuoteStatus($quote['id'], 'canceled');
                return 'canceled';
            }
            return time() > $quote['created'] + self::settings()['minutes'] * 60 ? 'expired' : 'waiting';
        }
        $wallet = AVideoPlugin::loadPlugin('YPTWallet');
        $wallet->processPaymentOnce('nano', [$hash], $users_id, function () use ($wallet, $quote, $users_id, $hash) {
            $wallet->addBalance($users_id, $quote['value'],
                "Nano (XNO) payment {$quote['xno']} XNO, block {$hash}",
                json_encode(['nano_block' => $hash, 'raw' => $quote['raw'], 'account' => $quote['account']]));
            return self::setQuoteStatus($quote['id'], 'success', $hash);
        });
        // A block already credited (by a concurrent check of this quote, or, which should never
        // happen, for another quote) is skipped by processPaymentOnce: report what was stored.
        $stored = self::getQuote($quote['id'], $users_id);
        if (!empty($stored) && $stored['status'] === 'success') {
            return 'paid';
        }
        _error_log("YPTWalletNano: block {$hash} matched quote {$quote['id']} but was already credited", AVideoLog::$ERROR);
        return 'waiting';
    }

    private static function setQuoteStatus($id, $status, $hash = null)
    {
        $log = new WalletLog($id);
        $data = json_decode((string) $log->getJson_data(), true) ?: [];
        if ($hash !== null) {
            $data['hash'] = $hash;
        }
        $log->setJson_data(json_encode($data));
        $log->setStatus($status);
        return !empty($log->save());
    }

    /** Re-checks the user's open quotes, at most every 30 seconds per session. */
    public static function reconcileUser($users_id)
    {
        if (!empty($_SESSION['YPTWalletNanoChecked']) && $_SESSION['YPTWalletNanoChecked'] > time() - 30) {
            return;
        }
        _session_start();
        $_SESSION['YPTWalletNanoChecked'] = time();
        foreach (self::openQuotes($users_id) as $quote) {
            try {
                self::check($quote, $users_id);
            } catch (\Throwable $th) {
                _error_log("YPTWalletNano: quote {$quote['id']} not checked: " . $th->getMessage(), AVideoLog::$WARNING);
            }
        }
    }
}
