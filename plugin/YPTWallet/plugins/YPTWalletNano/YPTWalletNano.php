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
 * The price is fixed in XNO, so only a send made while the quote is shown (plus a short grace
 * period) counts: a send made later would buy the credit at an old rate. Once that window is over
 * and the node had time to see every send made in it, the quote is either paid or closed. Its
 * amount stays reserved for a week, so a late send of it is credited to nobody.
 *
 * A quote is a wallet_log row of type "nanoQuote" with value 0 (so history, totals and the
 * admin's pending list never show it), status "pending", the raw amount in `information` and
 * the details in `json_data`.
 */
class YPTWalletNanoUserError extends RuntimeException
{
    // A message that can be shown to the buyer. Any other error is logged and shown generically.
}

class YPTWalletNano extends YPTWalletPlugin
{
    const QUOTE_TYPE = 'nanoQuote';
    const DEFAULT_RPC = 'https://rainstorm.city/api';
    /** A send made this long after the quote stopped being shown still counts (slow wallets, exchanges). */
    const PAY_GRACE_SECONDS = 900;
    /** After the payment window, the node gets this long to show a send made in it before the quote is closed. */
    const SETTLE_SECONDS = 300;
    /** A quote the node could never check (errors only) is closed this long after it was made; its amount is reserved a day longer. */
    const MATCH_SECONDS = 604800;
    /** Longest time a quote can be shown, so its window always fits in the week its amount is reserved. */
    const MAX_QUOTE_MINUTES = 1440;
    /** Quotes a user can have on screen at once; a new top-up of the same value reuses the open quote. */
    const MAX_OPEN_QUOTES = 3;
    /** Open quotes re-checked on one add-funds page view, oldest first. */
    const RECONCILE_LIMIT = 5;
    /** No top-up can ask for more XNO than exists (about 133 million). */
    const MAX_XNO = 133248297;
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
            'minutes' => min(self::MAX_QUOTE_MINUTES, max(5, intval($obj->NanoQuoteMinutes ?? 30))),
            'margin' => self::margin($obj->NanoMarginPercent ?? 0),
            'currency' => strtoupper((string) ($obj->currency ?? 'USD')),
        ];
    }

    /**
     * The configured node URL, or the default one. With advanced configurations disabled, the admin
     * form and save path keep the stored URL (NanoRPCURL is in getDangerousPluginSettings()), and
     * the stored URL is still used, like every other locked setting: a site that chose its own node
     * keeps trusting that node, not the public default.
     */
    public static function rpcUrl($configured)
    {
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
        $xno = floatval($xno);
        if (!is_finite($xno) || $xno > self::MAX_XNO) {
            throw new InvalidArgumentException('Nano amount out of range');
        }
        $milli = max(1, (int) ceil(round($xno * 1000, 6)));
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
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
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
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10]);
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

    /** Last second (Unix) the quote is shown at its rate. */
    public static function shownUntil(array $quote)
    {
        $minutes = !empty($quote['minutes']) ? intval($quote['minutes']) : self::settings()['minutes'];
        return intval($quote['created']) + min(self::MAX_QUOTE_MINUTES, max(5, $minutes)) * 60;
    }

    /** Last second (Unix) a send counts for the quote: while it is shown, plus the grace period. */
    public static function payUntil(array $quote)
    {
        return self::shownUntil($quote) + self::PAY_GRACE_SECONDS;
    }

    /**
     * $xno as an amount no quote of the last week asks for, or null when every tag for it is taken.
     * A quote's window is much shorter, but its amount stays reserved: a buyer who pays it late
     * must not fund a newer quote of someone else. Reusing an open quote of the same value and
     * MAX_OPEN_QUOTES keep one user from taking every tag of a price.
     */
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

    /**
     * The id of the user's quote on screen for the same top-up, which a new request reuses, or 0.
     * Throws when the user already has MAX_OPEN_QUOTES quotes on screen.
     */
    private static function reusableQuote($users_id, $value, array $settings)
    {
        $shown = 0;
        foreach (self::openQuotes($users_id) as $quote) {
            // Reuse only a quote with a few minutes left to pay.
            if (time() + 300 > self::shownUntil($quote)) {
                continue;
            }
            if ($quote['value'] == $value && $quote['account'] === $settings['account']
                && $quote['currency'] === $settings['currency'] && $quote['margin'] == $settings['margin']) {
                return $quote['id'];
            }
            $shown++;
        }
        if ($shown >= self::MAX_OPEN_QUOTES) {
            throw new YPTWalletNanoUserError(__('You already have open Nano payments. Pay one of them or wait until they expire, then try again.'));
        }
        return 0;
    }

    /** Creates a quote for a top-up of $value (wallet currency), or reuses the open one, and returns its wallet_log id. */
    public static function createQuote($users_id, $value)
    {
        $settings = self::settings();
        if (empty($settings['account'])) {
            throw new YPTWalletNanoUserError(__('Nano payments are not configured'));
        }
        $value = round(floatval($value), 2);
        if (!is_finite($value) || $value <= 0) {
            throw new YPTWalletNanoUserError(__('Invalid amount'));
        }
        $reuse = self::reusableQuote($users_id, $value, $settings);
        if ($reuse) {
            return $reuse;
        }
        // Format is checked locally; the checksum only a node (or a blake2b library) can verify.
        $valid = static::rpc('validate_account_number', ['account' => $settings['account']], $settings['rpc']);
        if (($valid['valid'] ?? '') !== '1') {
            throw new YPTWalletNanoUserError(__('The Nano receiving account is not valid. Please tell the site administrator.'));
        }
        $xno = self::priceXno($value, static::rate($settings['currency']), $settings['margin']);
        if (!is_finite($xno) || $xno <= 0 || $xno > self::MAX_XNO) {
            throw new YPTWalletNanoUserError(__('Invalid amount'));
        }
        $wallet = AVideoPlugin::loadPlugin('YPTWallet')->getOrCreateWallet($users_id);
        if (empty($wallet->getId())) {
            throw new RuntimeException('Cannot read the wallet');
        }
        // The amount is free only until a quote is saved with it: choose and save under one lock.
        if (!self::lock()) {
            throw new YPTWalletNanoUserError(__('Too many Nano payments are open right now. Please try again later.'));
        }
        try {
            // A second click while the first request was quoting reuses its quote.
            $reuse = self::reusableQuote($users_id, $value, $settings);
            if ($reuse) {
                return $reuse;
            }
            $raw = self::freeAmount($xno);
            if ($raw === null) {
                throw new YPTWalletNanoUserError(__('Too many Nano payments are open right now. Please try again later.'));
            }
            $id = WalletLog::addLog($wallet->getId(), 0, $wallet->getBalance(), 'Nano (XNO) top-up quote', json_encode([
                'account' => $settings['account'],
                'raw' => $raw,
                'value' => $value,
                'currency' => $settings['currency'],
                'margin' => $settings['margin'],
                'minutes' => $settings['minutes'],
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
     * once check() finds it paid, or closes it after its payment window (or after a week of errors).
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
            'minutes' => intval($data['minutes'] ?? 0),
            'created' => intval($data['created']),
            'hash' => $data['hash'] ?? null,
        ];
    }

    /**
     * Looks for the quote's payment and credits the wallet once if it arrived.
     * Returns the quote's status: 'paid', 'waiting', 'expired' (shown no longer, a send made in
     * time is still credited) or 'canceled' (no send in the payment window).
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
        // Only a send made while the quote was shown (plus the grace period) buys the credit at its
        // rate. A later send of the same amount is not this quote's, and may belong to a newer quote
        // that was given the amount after this window ended.
        $payUntil = self::payUntil($quote);
        try {
            $hash = self::findPayment($quote['account'], $quote['raw'], $quote['created'] - self::CLOCK_SKEW_SECONDS, $rpc,
                $payUntil + self::CLOCK_SKEW_SECONDS);
        } catch (\Throwable $th) {
            // Nothing could be decided. A quote the node never managed to check is not asked about forever.
            if (time() > $quote['created'] + self::MATCH_SECONDS) {
                self::setQuoteStatus($quote['id'], 'canceled');
                _error_log("YPTWalletNano: quote {$quote['id']} (raw {$quote['raw']}) closed without a successful check: " . $th->getMessage(), AVideoLog::$ERROR);
                return 'canceled';
            }
            throw $th;
        }
        if ($hash === null) {
            // The window is over and the node had time to show any send made in it: not paid.
            if (time() > $payUntil + self::CLOCK_SKEW_SECONDS + self::SETTLE_SECONDS) {
                self::setQuoteStatus($quote['id'], 'canceled');
                return 'canceled';
            }
            return time() > self::shownUntil($quote) ? 'expired' : 'waiting';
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

    /**
     * Re-checks the user's open quotes, oldest first and at most RECONCILE_LIMIT of them, at most
     * every 30 seconds per session. A checked quote whose window is over is paid or closed, so the
     * list drains. The node's answers are shared by the quotes of this run (same account history).
     */
    public static function reconcileUser($users_id, $rpc = null)
    {
        if (!empty($_SESSION['YPTWalletNanoChecked']) && $_SESSION['YPTWalletNanoChecked'] > time() - 30) {
            return;
        }
        _session_start();
        $_SESSION['YPTWalletNanoChecked'] = time();
        $answers = [];
        $nodeFailed = false;
        $node = $rpc ?: function ($action, $params) {
            return static::rpc($action, $params);
        };
        $shared = function ($action, $params) use (&$answers, &$nodeFailed, $node) {
            $key = $action . ' ' . json_encode($params);
            if (!array_key_exists($key, $answers)) {
                try {
                    $answers[$key] = $node($action, $params);
                } catch (\Throwable $th) {
                    $nodeFailed = true;
                    throw $th;
                }
            }
            return $answers[$key];
        };
        $quotes = array_slice(array_reverse(self::openQuotes($users_id)), 0, self::RECONCILE_LIMIT);
        foreach ($quotes as $quote) {
            try {
                self::check($quote, $users_id, $shared);
            } catch (\Throwable $th) {
                _error_log("YPTWalletNano: quote {$quote['id']} not checked: " . $th->getMessage(), AVideoLog::$WARNING);
            }
            // This runs while the add-funds page renders: when the node itself fails (down, slow,
            // timing out), the next quotes would only wait for it too. They are checked on a later
            // visit. A failure of one quote's own scan (too much history) does not stop the others.
            if ($nodeFailed) {
                break;
            }
        }
    }
}
