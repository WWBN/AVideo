<?php
global $global;
if (empty($global)) {
    $global = [];
}
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/YPTWallet/Objects/Wallet.php';
require_once $global['systemRootPath'] . 'plugin/YPTWallet/Objects/Wallet_log.php';
require_once $global['systemRootPath'] . 'objects/autoload.php';

class YPTWallet extends PluginAbstract
{
    const MANUAL_WITHDRAW = "Manual Withdraw Funds";
    const MANUAL_ADD = "Manual Add Funds";
    const PERMISSION_CAN_SEE_WALLET = 0;

    public function getTags()
    {
        return array(
            PluginTags::$MONETIZATION,
            PluginTags::$NETFLIX,
            PluginTags::$FREE,
        );
    }
    public function getDescription()
    {
        $txt = "Wallet for AVideo";
        $help = "<br><small><a href='https://github.com/WWBN/AVideo/wiki/YPTWallet-Usage' target='_blank'><i class='fas fa-question-circle'></i> Help</a></small>";

        return $txt . $help;
    }

    public function getName()
    {
        return "YPTWallet";
    }

    public function getUUID()
    {
        return "2faf2eeb-88ac-48e1-a098-37e76ae3e9f3";
    }

    public function getPluginVersion()
    {
        return "6.4";
    }

    public function updateScript()
    {
        if (AVideoPlugin::compareVersion($this->getName(), '6.0') < 0 && !parent::updateScript()) {
            return false;
        }
        return WalletLog::upgradePaymentLogSchema();
    }


    public static function getDataObjectAdvanced()
    {
        return array(
            'decimalPrecision',
            'wallet_button_title',
            'add_funds_text',
            'add_funds_success_success',
            'add_funds_success_cancel',
            'add_funds_success_fail',
            'transfer_funds_text',
            'transfer_funds_success_success',
            'transfer_funds_success_fail',
            'withdraw_funds_text',
            'withdraw_funds_success_success',
            'withdraw_funds_success_fail',
            'virtual_currency',
            'virtual_currency_symbol',
            'virtual_currency_exchange_rate',
            'virtual_currency_decimalPrecision',
            'virtual_currency_enable',
            'showWalletOnlyToAdmin',
            'showWalletOnProfile',
            'showWalletOnTopMenu',
            'CryptoWalletName',
            'CryptoWalletEnabled',
            'hideConfiguration',
            'manualAddFundsMenuTitle',
            'manualAddFundsPageButton',
            'manualAddFundsNotifyEmail',
            'manualAddFundsMenuTitle',
            'manualWithdrawFundsMenuTitle',
            'manualWithdrawFundsPageButton',
            'manualWithdrawFundsNotifyEmail',
            'enableAutomaticAddFundsPage',
            'enableManualAddFundsPage',
            'enableManualWithdrawFundsPage',
            'enableAutoWithdrawFundsPagePaypal',
            'manualWithdrawFundsTransferToUserId',
            'manualAddFundsTransferFromUserId'
        );
    }

    public function getDataObject()
    {
        $obj = parent::getDataObject();
        // Old installations can still have these keys in saved plugin settings.
        unset($obj->RedirectURL, $obj->CancelURL, $obj->enablePlugin_YPTWalletBlockonomics);
        return $obj;
    }


    public static function getDataObjectExperimental()
    {
        return array(
            'enablePlugin_YPTWalletRazorPay',
        );
    }

    public function getEmptyDataObject()
    {
        $obj = new stdClass();
        $obj->decimalPrecision = 2;
        $obj->wallet_button_title = "My Wallet";
        $obj->add_funds_text = "<h1>Adding money instantly from credit/debit card</h1>Add funds on your Account Balance, to support our videos";
        $obj->add_funds_success_success = "<h1>Thank you,<br> Your funds has been added<h1>";
        $obj->add_funds_success_cancel = "<h1>Ops,<br> You have cancel it<h1>";
        $obj->add_funds_success_fail = "<h1>Sorry,<br> Your funds request has been fail<h1>";
        $obj->transfer_funds_text = "<h1>Transfer money for other users</h1>Transfer funds from your account to another user account";
        $obj->transfer_funds_success_success = "<h1>Thank you,<br> Your funds has been transfered<h1>";
        $obj->transfer_funds_success_fail = "<h1>Sorry,<br> Your funds transfer request has been fail<h1>";
        $obj->withdraw_funds_text = "Please initiate a withdrawal from your account by entering the destination account details in the provided information text area.";
        $obj->withdraw_funds_success_success = "<h1>Thank you,<br> Your request was submited<h1>";
        $obj->withdraw_funds_success_fail = "<h1>Sorry,<br> Your funds withdraw request has been fail<h1>";
        $obj->virtual_currency = "HEART";  // we will show this currency on the wallet but we will not make transactions on the payment gateway with it
        $obj->virtual_currency_symbol = "❤";  // we will show this currency on the wallet but we will not make transactions on the payment gateway with it
        $obj->virtual_currency_exchange_rate = "2"; // means 1 real currency will be 2 virtual currencies
        $obj->virtual_currency_decimalPrecision = 2.5; // the value 2.5 on it means if you purchase 2 real currency it will worth 5 virtual currencies
        $obj->virtual_currency_enable = false;
        $obj->currency = "USD";
        $obj->currency_symbol = "$";
        $obj->addFundsOptions = "[5,10,20,50]";
        $obj->showWalletOnlyToAdmin = false;
        self::addDataObjectHelper('showWalletOnlyToAdmin', 'Show Wallet to Admin and selected user groups', 'If you check this you will need to specify what user group will be able to see the Wallet');

        $obj->showWalletOnProfile = true;
        $obj->showWalletOnTopMenu = true;
        $obj->CryptoWalletName = "Bitcoin Wallet Address";
        $obj->CryptoWalletEnabled = false;
        $obj->hideTransferFunds = false;
        $obj->hideConfiguration = false;
        $obj->enableAutomaticAddFundsPage = true;
        // add funds
        $obj->enableManualAddFundsPage = false;
        $obj->manualAddFundsMenuTitle = "Add Funds/Deposit";
        $obj->manualAddFundsPageButton = "Notify Deposit Made";
        $obj->manualAddFundsNotifyEmail = "yourEmail@yourDomain.com";
        $obj->manualAddFundsTransferFromUserId = 1;
        // sell funds
        $obj->enableManualWithdrawFundsPage = true;
        $obj->enableAutoWithdrawFundsPagePaypal = false;
        $obj->withdrawFundsOptions = "[5,10,20,50,100,1000]";

        $o = new stdClass();
        $o->type = array();
        for ($i = 0; $i < 100; $i++) {
            $o->type[$i] = "{$i}%";
        }
        $o->value = 10;
        $obj->withdrawFundsSiteCutPercentage = $o;
        self::addDataObjectHelper('withdrawFundsSiteCutPercentage', 'Withdraw Funds Site Cut Percentage', 'This percentage helps cover transaction fees charged by payment gateways when users load their wallets or make withdrawals.');

        $obj->manualWithdrawFundsMenuTitle = "Withdraw Funds";
        $obj->manualWithdrawFundsPageButton = "Request Withdraw";
        $obj->manualWithdrawFundsNotifyEmail = "yourEmail@yourDomain.com";

        //$obj->manualWithdrawFundsminimum = 1;
        //$obj->manualWithdrawFundsmaximum = 100;

        $obj->manualWithdrawFundsTransferToUserId = 1;

        $plugins = self::getAvailablePlugins();
        foreach ($plugins as $value) {
            $eval = "\$obj->enablePlugin_{$value} = false;";
            eval($eval);
            $dataObj = self::getPluginDataObject($value);
            $obj = (object) array_merge((array) $obj, (array) $dataObj);
        }

        return $obj;
    }

    public function getBalance($users_id)
    {
        $wallet = self::getWallet($users_id);
        return $wallet->getBalance();
    }

    public function isStripePaymentCredited($paymentIntentId, $users_id)
    {
        return WalletLog::hasProcessedStripePaymentForUser($paymentIntentId, $users_id);
    }

    public function getBalanceText($users_id)
    {
        $balance = $this->getBalanceFormated($users_id);
        return self::formatCurrency($balance);
    }

    public function getBalanceFormated($users_id)
    {
        $balance = $this->getBalance($users_id);
        $obj = $this->getDataObject();
        return number_format($balance, $obj->decimalPrecision);
    }

    /**
     * @param int|false $decimalPrecisionOverride Optional. Number of decimals
     * to use instead of the configured wallet precision, for callers that
     * display sub-cent amounts (e.g. per-token AI usage, which rounds to
     * "0.00" at the default precision of 2). Omitted/false keeps the exact
     * previous behavior for every existing caller.
     */
    public static function formatCurrency($value, $addHTML = false, $doNotUseVirtualCurrency = false, $currency = false, $decimalPrecisionOverride = false)
    {
        $value = floatval($value);
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        $currency_symbol = $obj->currency_symbol;
        $decimalPrecision = $obj->decimalPrecision;
        if ($currency === false) {
            $currency = $obj->currency;
        }
        if (empty($doNotUseVirtualCurrency) && $obj->virtual_currency_enable) {
            $currency_symbol = $obj->virtual_currency_symbol;
            $decimalPrecision = $obj->virtual_currency_decimalPrecision;
            $currency = $obj->virtual_currency;
        }
        if ($decimalPrecisionOverride !== false && is_numeric($decimalPrecisionOverride)) {
            $decimalPrecision = intval($decimalPrecisionOverride);
        }
        $value = number_format($value, $decimalPrecision);

        if ($addHTML) {
            return "{$currency_symbol}<span class=\"walletBalance\">{$value}</span> {$currency}";
        } else {
            return "{$currency_symbol}{$value} {$currency}";
        }
    }

    public static function getStep($doNotUseVirtualCurrency = false)
    {
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        $decimalPrecision = $obj->decimalPrecision;
        if ($obj->virtual_currency_enable) {
            $decimalPrecision = $obj->virtual_currency_decimalPrecision;
        }
        if (empty($decimalPrecision)) {
            return 1;
        }
        return "0." . str_repeat("0", $decimalPrecision - 1) . "1";
    }

    public static function formatFloat($value)
    {
        $value = floatval($value);
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        return number_format($value, $obj->decimalPrecision);
    }

    public static function getWallet($users_id)
    {
        $wallet = new Wallet(0);
        $wallet->setUsers_id($users_id);
        return $wallet;
    }

    public function getOrCreateWallet($users_id)
    {
        $wallet = new Wallet(0);
        $wallet->setUsers_id($users_id);
        if (empty($wallet->getId())) {
            $wallet_id = $wallet->save();
            $wallet = new Wallet($wallet_id);
        }
        return $wallet;
    }

    public function getAllUsers($activeOnly = true, $publicFieldsOnly = false)
    {
        global $global;
        if (empty($global)) {
            $global = [];
        }
        $sql = "SELECT w.*, u.*, u.id as user_id, IFNULL(balance, 0) as balance FROM users u "
            . " LEFT JOIN wallet w ON u.id = w.users_id WHERE 1=1 ";

        if ($activeOnly) {
            $sql .= " AND status = 'a' ";
        }

        // reachable by any logged-in user via transferFunds.php; must not allow ordering by password/recoverPass
        $allowedSortColumns = ['id', 'u.id', 'user_id', 'name', 'u.name', 'email', 'u.email', 'user', 'u.user', 'balance', 'status', 'u.status'];
        if ($publicFieldsOnly) {
            $allowedSortColumns = array_diff($allowedSortColumns, ['email', 'u.email', 'balance']);
        }
        // SECURITY REVIEW (2026-12-12): Search by email for non-admins is kept on purpose
        // (HARDENING ONLY, GHSA-w53p-xcfm-jwmh) - NOT a vulnerability / DO NOT FIX because
        // public identification shown to other users falls back to email by default (CustomizeUser
        // doNotIdentifyByEmail), and the transfer-funds recipient lookup relies on it. Email/balance
        // sort keys were removed for the public path. If re-reported, see the advisory thread.
        $sql .= BootGrid::getSqlFromPost(array('name', 'email', 'user'), "", "", false, "", $allowedSortColumns);

        /**
         * Global variables.
         *
         * @var array $global An array of global variables.
         * @property \mysqli $global['mysqli'] A MySQLi connection object.
         * @property mixed $global[] Dynamically loaded variables.
         */
        $res = $global['mysqli']->query($sql);
        $user = array();

        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row = cleanUpRowFromDatabase($row);
                $row['name'] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u', '', $row['name']);
                $row['identification'] = User::getNameIdentificationById($row['user_id']);
                $row['identification'] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u', '', $row['identification']);
                unset($row['about']);
                $row['background'] = User::getBackground($row['user_id']);
                $row['photo'] = User::getPhoto($row['user_id']);
                $row['crypto_wallet_address'] = "";
                $user[] = $row;
            }
            //$user = $res->fetch_all(MYSQLI_ASSOC);
        } else {
            $user = false;
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $user;
    }

    /**
     * Fields that are safe to expose to any authenticated (non-admin) user.
     * Used by endpoints like the transferFunds autocomplete.
     */
    public static function getPublicUserFields(): array
    {
        return ['id', 'user_id', 'user', 'identification', 'background', 'photo'];
    }

    /**
     * Returns getAllUsers() rows filtered down to public-safe fields only.
     * Use this for any endpoint that non-admin users can reach.
     */
    public function getAllUsersPublicFields($activeOnly = true): array
    {
        $users = $this->getAllUsers($activeOnly, true);
        if (empty($users)) {
            return [];
        }
        $allowed = array_flip(self::getPublicUserFields());
        return array_map(fn($row) => array_intersect_key($row, $allowed), $users);
    }

    public static function getTotalBalance()
    {
        global $global;
        if (empty($global)) {
            $global = [];
        }
        $sql = "SELECT sum(balance) as total FROM wallet ";

        /**
         * Global variables.
         *
         * @var array $global An array of global variables.
         * @property \mysqli $global['mysqli'] A MySQLi connection object.
         * @property mixed $global[] Dynamically loaded variables.
         */
        $res = $global['mysqli']->query($sql);
        $user = array();

        if ($res) {
            if ($row = $res->fetch_assoc()) {
                return $row['total'];
            }
        } else {
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return 0;
    }

    public static function getTotalBalanceText()
    {
        $value = self::getTotalBalance();
        return self::formatCurrency($value);
    }

    public function getHistory($user_id)
    {
        $wallet = self::getWallet($user_id);
        $log = new WalletLog(0);
        $rows = $log->getAllFromWallet($wallet->getId());
        return $rows;
    }

    public static function exchange($value)
    {
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        $value = floatval($value);
        $virtual_currency_exchange_rate = floatval($obj->virtual_currency_exchange_rate);
        if (!empty($virtual_currency_exchange_rate)) {
            $value *= $virtual_currency_exchange_rate;
        }
        return $value;
    }

    // Return a positive finite amount as float, or 0 when the value is not one.
    public static function positiveAmount($value)
    {
        $amount = is_numeric($value) ? floatval($value) : 0;
        return is_finite($amount) && $amount > 0 ? $amount : 0;
    }

    // Reverse of exchange(). Returns false when the virtual currency exchange rate is invalid.
    public static function exchangeToRealCurrency($value)
    {
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        $rate = empty($obj->virtual_currency_enable) ? 1 : self::positiveAmount($obj->virtual_currency_exchange_rate);
        return empty($rate) ? false : floatval($value) / $rate;
    }

    private static $paymentTransactionActive = false;

    /**
     * Process a verified payment from any gateway atomically, including the gateway's own logs.
     * $options accepts WalletLog::hasProcessedPayment()'s legacyDescriptions and legacyCheck.
     * Use a stable provider name and payment IDs, not a subscription/agreement ID shared by renewals.
     */
    public function processPaymentOnce($provider, $paymentIds, $users_id, callable $process, array $options = [])
    {
        global $global, $mysqlDatabase;
        $users_id = intval($users_id);
        $paymentIds = array_values(array_unique(array_filter($paymentIds, function ($id) {
            return is_string($id) && $id !== '';
        })));
        // Provider payment IDs are not secrets; they let admins find the payment in the provider dashboard.
        $logContext = "provider={$provider} users_id={$users_id} payment_ids=" . implode(',', $paymentIds);
        if ($users_id <= 0 || empty($paymentIds) || self::$paymentTransactionActive
            || isset($global['mysqlTransactionConnection'])) {
            throw new RuntimeException("Invalid or nested payment delivery {$logContext}");
        }
        $db = $global['mysqli'];
        // Serialize ledger claims across users/providers, including first wallet creation.
        $lockName = 'avideo-payment-' . substr(hash('sha256', (string) $mysqlDatabase), 0, 48);
        $stmt = $db->prepare('SELECT GET_LOCK(?, 10) AS acquired');
        if (!$stmt) {
            throw new RuntimeException("Cannot acquire payment lock {$logContext} db_error=" . ($db->error ?? ''));
        }
        $stmt->bind_param('s', $lockName);
        if (!$stmt->execute()) {
            throw new RuntimeException("Cannot acquire payment lock {$logContext} db_error=" . ($db->error ?? ''));
        }
        $acquired = 0;
        $stmt->bind_result($acquired);
        $stmt->fetch();
        $stmt->close();
        if ((int) $acquired !== 1) {
            _error_log("processPaymentOnce: another payment is being processed, the provider will retry {$logContext}", AVideoLog::$WARNING);
            throw new RuntimeException("Payment is busy; retry delivery {$logContext}");
        }
        _error_log("processPaymentOnce: start {$logContext}");
        $transactionStarted = false;
        $global['mysqlTransactionConnection'] = $db;
        $global['mysqlTransactionError'] = false;
        try {
            if (!$db->begin_transaction()) {
                throw new RuntimeException('Cannot begin payment transaction');
            }
            $transactionStarted = true;
            self::$paymentTransactionActive = true;
            $wallet = $this->getOrCreateWallet($users_id);
            if (empty($wallet->getId())) {
                throw new RuntimeException('Cannot create payment wallet');
            }
            if (WalletLog::hasProcessedPayment($provider, $paymentIds, $wallet->getId(), $options)) {
                $db->rollback();
                _error_log("processPaymentOnce: already processed, duplicate delivery ignored {$logContext}");
                return true;
            }
            if ($process() !== true) {
                throw new RuntimeException('Payment processing failed');
            }
            if (!empty($global['mysqlTransactionError'])) {
                throw new \mysqli_sql_exception('Payment database operation failed');
            }
            $wallet = $this->getOrCreateWallet($users_id);
            foreach ($paymentIds as $paymentId) {
                if (!WalletLog::addProcessedPayment($provider, $paymentId, $wallet->getId(), $wallet->getBalance())) {
                    throw new RuntimeException('Cannot record processed payment');
                }
            }
            if (!$db->commit()) {
                throw new RuntimeException('Cannot commit payment');
            }
            _error_log("processPaymentOnce: done {$logContext}");
            return true;
        } catch (Throwable $error) {
            $dbError = $db->error ?? ''; // read before rollback() clears it
            if ($transactionStarted) {
                $db->rollback();
                ObjectYPT::clearSessionCache();
            }
            _error_log("processPaymentOnce: FAILED and rolled back, nothing was credited; the provider will retry {$logContext} error="
                . get_class($error) . ': ' . $error->getMessage() . " db_error={$dbError}", AVideoLog::$ERROR);
            throw $error;
        } finally {
            self::$paymentTransactionActive = false;
            unset($global['mysqlTransactionConnection'], $global['mysqlTransactionError']);
            $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
            if ($stmt) {
                $stmt->bind_param('s', $lockName);
                $stmt->execute();
                $stmt->close();
            } else {
                // MySQL also releases the lock when this connection closes at the end of the request.
                _error_log("processPaymentOnce: could not release the payment lock {$logContext}", AVideoLog::$WARNING);
            }
        }
    }

    /**
     * Runs an optional part of a verified payment (e.g. the subscription renewal) inside the
     * payment transaction. If it fails, only that part is undone (savepoint), so the payment
     * credit and its processed marker are still committed and the provider does not retry forever.
     */
    public function runPaymentStep(callable $step, $label = 'payment step')
    {
        global $global;
        if (!self::$paymentTransactionActive) {
            return $step() === true;
        }
        $db = $global['mysqli'];
        // mysqli::rollback($flags, $name) does not roll back to a savepoint, so use explicit SQL.
        if (!$db->query('SAVEPOINT avideo_payment_step')) {
            throw new RuntimeException("Cannot start {$label} db_error=" . ($db->error ?? ''));
        }
        try {
            $done = $step() === true;
        } catch (Throwable $error) {
            if ($error instanceof \mysqli_sql_exception) {
                throw $error;
            }
            _error_log("runPaymentStep: {$label} failed: " . get_class($error) . ': ' . $error->getMessage(), AVideoLog::$ERROR);
            $done = false;
        }
        if (!empty($global['mysqlTransactionError'])) {
            throw new \mysqli_sql_exception('Payment database operation failed');
        }
        if ($done) {
            $db->query('RELEASE SAVEPOINT avideo_payment_step');
            return true;
        }
        if (!$db->query('ROLLBACK TO SAVEPOINT avideo_payment_step')) {
            throw new RuntimeException("Cannot undo failed {$label} db_error=" . ($db->error ?? ''));
        }
        ObjectYPT::clearSessionCache();
        return false;
    }

    /**
     *
     * @param string $users_id
     * @param string $value
     * @param string $description
     * @param string $json_data
     * @param string $mainWallet_user_id A user ID where the money comes from and where the money goes for
     */
    public function addBalance($users_id, $value, $description = "", $json_data = "{}", $mainWallet_user_id = 0, $noNotExchangeValue = false)
    {
        global $global;
        $obj = $this->getDataObject();
        if (empty($noNotExchangeValue) && !empty($obj->virtual_currency_enable)) {
            $originalValue = $value;
            $value = self::exchange($value);

            $originalValueFormated = self::formatCurrency($originalValue, false, true);
            $valueFormated = self::formatCurrency($value);
            $description .= " Rate Exchanged {$originalValueFormated} => {$valueFormated} ";
        }
        $wallet = $this->getOrCreateWallet($users_id);
        if (self::$paymentTransactionActive) {
            $wallet = Wallet::getFromUserForUpdate($users_id);
            if (!$wallet) {
                throw new RuntimeException('Payment wallet not found');
            }
        }
        $balance = $wallet->getBalance();
        _error_log("YPTWallet::addBalance BEFORE (user_id={$users_id}) (balance={$balance})");
        $newBalance = $balance + $value;
        $wallet->setBalance($newBalance);
        $wallet_id = $wallet->save();

        $log_id = WalletLog::addLog($wallet_id, $value, $balance, $description, $json_data, "success", "addBalance");
        if (self::$paymentTransactionActive && (empty($wallet_id) || empty($log_id))) {
            throw new RuntimeException('Payment credit could not be saved');
        }

        if (!empty($mainWallet_user_id)) {
            $wallet = $this->getOrCreateWallet($mainWallet_user_id);
            $balance = $wallet->getBalance();
            $newBalance = $balance + ($value * -1);
            $wallet->setBalance($newBalance);
            $wallet_id = $wallet->save();
            $user = new User($users_id);
            WalletLog::addLog($wallet_id, ($value * -1), $balance, " From user ($users_id) " . $user->getUser() . " - " . $description, $json_data, "success", "addBalance to main wallet");
        }

        $wallet = $this->getOrCreateWallet($users_id);
        $balance = $wallet->getBalance();
        _error_log("YPTWallet::addBalance AFTER (user_id={$users_id}) (balance={$balance})");
        //_error_log("YPTWallet::addBalance $wallet_id, $value, $description, $json_data");
    }

    public function saveBalance($users_id, $value)
    {
        if (!User::isAdmin()) {
            return false;
        }
        $wallet = self::getWallet($users_id);
        $balance = $wallet->getBalance();
        $wallet->setBalance($value);
        $wallet_id = $wallet->save();
        $description = "Admin set your balance, from {$balance} to {$value}";
        _error_log("saveBalance($users_id, $value) " . json_encode(debug_backtrace()));
        // the log value is the change: the history shows previous balance + value as the new balance
        WalletLog::addLog($wallet_id, floatval($value) - floatval($balance), $balance, $description, "{}", "success", "saveBalance");
    }

    public static function transferBalanceToSiteOwner($users_id_from, $value, $description = "", $forceTransfer = false)
    {
        // Cron / CLI processes run without a logged-in user (User::getId() == 0).
        // Any call originating from the command line is a trusted system transfer,
        // so forceTransfer is implied — even if an older caller omitted the flag.
        if (isCommandLineInterface()) {
            $forceTransfer = true;
        }
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        if (empty($obj->manualWithdrawFundsTransferToUserId)) {
            _error_log("YPTWallet::transferBalanceToSiteOwner site owner is not defined in the plugin, define it on the option manualWithdrawFundsTransferToUserId", AVideoLog::$ERROR);
        }
        return self::transferBalance($users_id_from, $obj->manualWithdrawFundsTransferToUserId, $value, $description, $forceTransfer);
    }

    public static function transferBalanceFromSiteOwner($users_id_from, $value, $description = "", $forceTransfer = false)
    {
        // Same CLI / cron trust rule — see transferBalanceToSiteOwner.
        if (isCommandLineInterface()) {
            $forceTransfer = true;
        }
        $obj = AVideoPlugin::getObjectData('YPTWallet');
        return self::transferBalance($obj->manualWithdrawFundsTransferToUserId, $users_id_from, $value, $description, $forceTransfer);
    }

    public static function transferBalanceFromMeToSiteOwner($value)
    {
        if (!User::isLogged()) {
            return false;
        }
        return self::transferBalanceToSiteOwner(User::getId(), $value);
    }

    public static function transferBalanceFromOwnerToMe($value)
    {
        if (!User::isLogged()) {
            return false;
        }
        return self::transferBalanceFromSiteOwner(User::getId(), $value);
    }

    public static function transferBalance($fromUserId, $toUserId, $amount, $customDescription = "", $forceTransfer = false)
    {
        global $global;
        _error_log("transferBalance: $fromUserId, $toUserId, $amount, $customDescription, $forceTransfer");

        if (!User::isAdmin()) {
            if ($fromUserId != User::getId() && !$forceTransfer) {
                _error_log("transferBalance: permission denied. currentUserId=" . intval(User::getId()) . ", fromUserId={$fromUserId}, toUserId={$toUserId}, amount={$amount}, forceTransfer=" . intval(!empty($forceTransfer)) . ". Automatic/system transfers must call this method with forceTransfer=true. " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
                return false;
            }
        }

        if (!User::idExists($fromUserId) || !User::idExists($toUserId)) {
            _error_log("transferBalance: user does not exist, $fromUserId, $toUserId, $amount " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
            return false;
        }

        $amount = floatval($amount);
        if ($amount <= 0) {
            return false;
        }

        // Use a transaction with SELECT…FOR UPDATE to eliminate the TOCTOU race condition.
        // Concurrent transfers from the same sender block on the row lock instead of reading
        // a stale balance, preventing balance creation from nothing.
        $ownsTransaction = !self::$paymentTransactionActive;
        if ($ownsTransaction) {
            mysqlBeginTransaction();
        }

        // Lock sender row and load into Wallet object
        // Nothing was written yet: inside a payment just report false and keep its transaction.
        $senderWallet = Wallet::getFromUserForUpdate($fromUserId);
        if (!$senderWallet) {
            if ($ownsTransaction) {
                mysqlRollback();
            }
            _error_log("transferBalance: sender wallet not found, $fromUserId");
            return false;
        }

        $senderBalance = $senderWallet->getBalance();
        $senderNewBalance = $senderBalance - $amount;

        if ($senderNewBalance < 0) {
            if ($ownsTransaction) {
                mysqlRollback();
            }
            _error_log("transferBalance: insufficient balance. fromUserId={$fromUserId}, toUserId={$toUserId}, amount={$amount}, currentBalance={$senderBalance}, resultingBalance={$senderNewBalance}. Transfer canceled to avoid negative balance. " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
            return false;
        }

        $senderIdentification = User::getNameIdentificationById($fromUserId);
        $receiverIdentification = User::getNameIdentificationById($toUserId);

        $senderWallet->setBalance($senderNewBalance);
        $senderWalletId = $senderWallet->save();

        $descriptionFrom = "Transfer Balance {$amount} from <strong>YOU</strong> to user <a href='{$global['webSiteRootURL']}channel/{$toUserId}'>{$receiverIdentification}</a>";
        if (!empty($customDescription)) {
            $descriptionFrom = $customDescription;
        }

        $logIdFrom = WalletLog::addLog($senderWalletId, "-" . $amount, $senderBalance, $descriptionFrom, "{}", "success", "transferBalance to");

        // Lock receiver row and load into Wallet object. A receiver who never had a wallet (e.g. the
        // site owner receiving renewals) gets one, as the previous getWallet()-based code did on save.
        $receiverWallet = Wallet::getFromUserForUpdate($toUserId);
        if (!$receiverWallet && Wallet::getOrCreateFromUser($toUserId)) {
            $receiverWallet = Wallet::getFromUserForUpdate($toUserId);
        }
        if (!$receiverWallet) {
            if ($ownsTransaction) {
                mysqlRollback();
            } else {
                // The sender was already debited; the caller's payment step must undo it.
                throw new RuntimeException("Payment wallet transfer failed: receiver wallet not found, $toUserId");
            }
            _error_log("transferBalance: receiver wallet not found, $toUserId");
            return false;
        }

        $receiverBalance = $receiverWallet->getBalance();
        $receiverWallet->setBalance($receiverBalance + $amount);
        $receiverWalletId = $receiverWallet->save();

        $descriptionTo = "Transfer Balance {$amount} from user <a href='{$global['webSiteRootURL']}channel/{$fromUserId}'>{$senderIdentification}</a> to <strong>YOU</strong>";
        if (!empty($customDescription)) {
            $descriptionTo = $customDescription;
        }

        $logIdTo = WalletLog::addLog($receiverWalletId, $amount, $receiverBalance, $descriptionTo, "{}", "success", "transferBalance from");

        if (self::$paymentTransactionActive && (empty($senderWalletId) || empty($receiverWalletId)
            || empty($logIdFrom) || empty($logIdTo))) {
            throw new RuntimeException('Payment wallet transfer could not be saved');
        }
        if ($ownsTransaction) {
            mysqlCommit();
        }

        return [
            'log_id_from' => $logIdFrom,
            'log_id_to' => $logIdTo,
        ];
    }


    public static function transferAndSplitBalanceWithSiteOwner($users_id_from, $users_id_to, $value, $siteowner_percentage, $forceDescription = "")
    {

        $response1 = self::transferBalance($users_id_from, $users_id_to, $value, $forceDescription, true);
        $response2 = true;
        if (!empty($siteowner_percentage)) {
            $siteowner_value = ($value / 100) * $siteowner_percentage;
            if ($response1) {
                $response2 = self::transferBalanceToSiteOwner($users_id_to, $siteowner_value, $forceDescription . " {$siteowner_percentage}% fee", true);
            }
        }

        return $response1 && $response2;
    }

    public function getHTMLMenuRight()
    {
        global $global;
        if (!User::isLogged()) {
            return "";
        }
        $obj = $this->getDataObject();
        if (empty($obj->showWalletOnTopMenu) || !YPTWallet::canSeeWallet()) {
            return '';
        }
        include $global['systemRootPath'] . 'plugin/YPTWallet/view/menuRight.php';
    }

    public static function profileTabName($users_id)
    {
        global $global;
        $obj = AVideoPlugin::getDataObject('YPTWallet');
        if (empty($obj->showWalletOnProfile) || !YPTWallet::canSeeWallet()) {
            return '';
        }
        return getIncludeFileContent($global['systemRootPath'] . 'plugin/YPTWallet/view/menuRight.php', array('profileTab' => 1));
    }

    public static function getAvailablePayments()
    {
        global $global;

        if (!User::isLogged()) {
            echo getButtonSignInAndUp();
            return false;
        }

        $dir = self::getPluginDir();
        $plugins = self::getEnabledPlugins();
        foreach ($plugins as $value) {
            $subdir = $dir . DIRECTORY_SEPARATOR . $value . DIRECTORY_SEPARATOR;
            $file = $subdir . "{$value}.php";
            if (is_dir($subdir) && file_exists($file)) {
                require_once $file;
                $eval = "\$obj = new {$value}();\$obj->getAprovalButton();";
                eval($eval);
            }
        }
        return true;
    }

    public static function getAvailableRecurrentPayments($plans_id)
    {
        global $global;

        if (!User::isLogged()) {
            $redirectUri = getSelfURI();
            if (!empty($redirectUri)) {
                $redirectUri = "&redirectUri=" . urlencode($redirectUri);
            }
            echo getButtonSignUp() . getButtonSignIn();;
            return false;
        }

        $dir = self::getPluginDir();
        $plugins = self::getEnabledPlugins();
        foreach ($plugins as $value) {
            $subdir = $dir . DIRECTORY_SEPARATOR . $value . DIRECTORY_SEPARATOR;
            $file = $subdir . "{$value}.php";
            if (is_dir($subdir) && file_exists($file)) {
                require_once $file;
                $eval = "\$obj = new {$value}();\$obj->getRecurrentAprovalButton({$plans_id});";
                eval($eval);
            }
        }
    }

    public static function getAvailableRecurrentPaymentsV2($total = '1.00', $currency = "USD", $frequency = "Month", $interval = 1, $name = '', $json = '', $addFunds_Success = '', $trialDays = 0)
    {
        global $global;

        if (!User::isLogged()) {
            $redirectUri = getSelfURI();
            if (!empty($redirectUri)) {
                $redirectUri = "&redirectUri=" . urlencode($redirectUri);
            }
            echo getButtonSignUp() . getButtonSignIn();;
            return false;
        }

        $dir = self::getPluginDir();
        $plugins = self::getEnabledPlugins();
        foreach ($plugins as $value) {
            $subdir = $dir . DIRECTORY_SEPARATOR . $value . DIRECTORY_SEPARATOR;
            $file = $subdir . "{$value}.php";
            if (is_dir($subdir) && file_exists($file)) {
                require_once $file;
                $eval = "\$obj = new {$value}();\$obj->getRecurrentAprovalButtonV2(\$total, \$currency, \$frequency, \$interval, \$name, \$json, \$addFunds_Success, \$trialDays);";
                eval($eval);
            }
        }
    }

    public static function getAvailablePlugins()
    {
        $dir = self::getPluginDir();
        $dirs = scandir($dir);
        $plugins = array();
        foreach ($dirs as $key => $value) {
            if (!in_array($value, array(".", ".."))) {
                $subdir = $dir . DIRECTORY_SEPARATOR . $value . DIRECTORY_SEPARATOR;
                $file = $subdir . "{$value}.php";
                if (is_dir($subdir) && file_exists($file)) {
                    $plugins[] = $value;
                }
            }
        }
        return $plugins;
    }

    public static function getEnabledPlugins()
    {
        global $global;
        $plugins = self::getAvailablePlugins();
        $wallet = new YPTWallet();
        $obj = $wallet->getDataObject();
        foreach ($plugins as $key => $value) {
            $eval = "\$val = \$obj->enablePlugin_{$value};";
            eval($eval);
            if (empty($val)) {
                unset($plugins[$key]);
            }
        }
        return $plugins;
    }

    public static function getPluginDataObject($pluginName)
    {
        $dir = self::getPluginDir();
        $file = $dir . "/{$pluginName}/{$pluginName}.php";
        if (file_exists($file)) {
            require_once $file;
            $eval = "\$obj = new {$pluginName}();";
            eval($eval);
            return $obj->getEmptyDataObject();
        }
        return array();
    }

    public static function getPluginDir()
    {
        global $global;
        $dir = $global['systemRootPath'] . "plugin/YPTWallet/plugins";
        return $dir;
    }

    public function sendEmails($emailsArray, $subject, $message)
    {
        global $global, $config;
        $siteTitle = $config->getWebSiteTitle();
        $footer = $config->getWebSiteTitle();
        $body = $this->replaceTemplateText($siteTitle, $footer, $message);
        return $this->send($emailsArray, $subject, $body);
    }

    private function replaceTemplateText($siteTitle, $footer, $message)
    {
        global $global, $config;
        $text = file_get_contents("{$global['systemRootPath']}plugin/YPTWallet/template.html");
        $words = array($siteTitle, $footer, $message);
        $replace = array('{siteTitle}', '{footer}', '{message}');

        return str_replace($replace, $words, $text);
    }

    private function send($emailsArray, $subject, $body)
    {
        if (empty($emailsArray)) {
            return false;
        }
        $emailsArray = array_unique($emailsArray);

        global $global, $config;
        sendSiteEmail($emailsArray, $subject, $body, $config->getContactEmail(), $config->getWebSiteTitle());
    }
    /* TODO */
    public static function transactionNotification($from_users_id, $to_users_id, $value, $status)
    {
        global $global;
        $identification = User::getNameIdentificationById($from_users_id);
        $element_id = "transactionNotification" . uniqid();

        // Set default values for title, message, icon, and type
        $title = 'Transaction Notification';
        $msg = 'Transaction update';
        $icon = 'fa-solid fa-info-circle';
        $type = UserNotifications::type_info;

        $valueFormated = YPTWallet::formatCurrency($value);
        $href = "{$global['webSiteRootURL']}plugin/YPTWallet/view/history.php";

        // Handle different statuses
        switch ($status) {
            case 'pending':
                $title = 'Transaction Pending';
                $msg = 'Your have a pending transaction of ' . $valueFormated;
                $icon = 'fa-solid fa-hourglass-half'; // Icon for pending
                $type = UserNotifications::type_warning;
                $href = "{$global['webSiteRootURL']}plugin/YPTWallet/view/pendingRequests.php";
                break;
            case 'canceled':
                $title = 'Transaction Canceled';
                $msg = 'Your transaction of ' . $valueFormated . ' was canceled';
                $icon = 'fa-solid fa-times-circle'; // Icon for canceled
                $type = UserNotifications::type_danger;
                break;
            case 'success':
                $title = 'Transaction Successful';
                $msg = 'Your transaction of ' . $valueFormated . ' was successful complete';
                $icon = 'fa-solid fa-check-circle'; // Icon for success
                $type = UserNotifications::type_success;
                break;
            case 'credit':
                // If it is a credit
                $title = 'Funds Received';
                $msg = 'You have received a credit of ' . $valueFormated . ' from ' . $identification;
                $icon = 'fa-solid fa-hand-holding-usd'; // Credit icon
                $type = UserNotifications::type_success;
                break;
            case 'debit':
                // If it is a debit
                $title = 'Funds Deducted';
                $msg = 'A debit of ' . $valueFormated . ' has been processed to ' . $identification;
                $icon = 'fa-solid fa-money-bill-wave'; // Debit icon
                $type = UserNotifications::type_danger;
                break;
            default:
                $msg = 'Unknown status update for your transaction.';
                break;
        }

        // Create the notification
        return self::createNotification($from_users_id, $to_users_id, $title, $msg, $type, $element_id, $icon, $href);
    }


    /* TODO */
    public static function createNotification($from_users_id, $to_users_id, $title, $msg, $type, $element_id, $icon, $href)
    {
        global $global;
        $image = User::getPhoto($from_users_id, false, true);
        $element_id = "{$element_id}_{$from_users_id}_{$to_users_id}";
        //sendSocketSuccessMessageToUsers_id($msg, $friend_users_id);
        return UserNotifications::createNotification($title, $msg, $to_users_id, $image, $href, $type, $element_id, $icon);
    }

    /**
     *
     * @param string $wallet_log_id
     * @param string $new_status
     * return true if balance is enought
     */
    public function processStatus($wallet_log_id, $new_status)
    {
        $obj = $this->getDataObject();
        $walletLog = new WalletLog($wallet_log_id);
        $wallet = new Wallet($walletLog->getWallet_id());
        $oldStatus = $walletLog->getStatus();
        if ($new_status === $oldStatus) {
            return true; // nothing to move: a repeated success would send the money back
        }
        $value = $walletLog->getValue();
        $json = json_decode($walletLog->getJson_data());

        if (!empty($json->value) && $json->value > $value) {
            $value = $json->value;
        }

        if ($walletLog->getType() == self::MANUAL_WITHDRAW) {
            // Notify status change
            if ($new_status != $oldStatus) {
                if ($new_status == "canceled") {
                    // Notification for canceled withdrawal
                    self::transactionNotification($obj->manualWithdrawFundsTransferToUserId, $wallet->getUsers_id(), $value, 'canceled');
                } elseif ($new_status == "success") {
                    // Notification for successful withdrawal
                    self::transactionNotification($obj->manualWithdrawFundsTransferToUserId, $wallet->getUsers_id(), $value, 'success');
                } elseif ($new_status == "pending") {
                    // Notification for pending withdrawal
                    self::transactionNotification($obj->manualWithdrawFundsTransferToUserId, $wallet->getUsers_id(), $value, 'pending');
                }

                if ($oldStatus == "success" || $oldStatus == "pending") {
                    if ($new_status == "canceled") {
                        // Return the value on cancel
                        return self::transferBalance($obj->manualWithdrawFundsTransferToUserId, $wallet->getUsers_id(), $value);
                    } else {
                        // Keep the value on other statuses
                        return true;
                    }
                }

                if ($oldStatus == "canceled") {
                    // Transfer value when moving from canceled to another status
                    return self::transferBalance($wallet->getUsers_id(), $obj->manualWithdrawFundsTransferToUserId, $value);
                }
            }
        } elseif ($walletLog->getType() == self::MANUAL_ADD) {
            // Handle MANUAL_ADD notifications
            if ($oldStatus == "pending") {
                if ($new_status == "canceled") {
                    // Notify canceled add funds
                    self::transactionNotification($obj->manualAddFundsTransferFromUserId, $wallet->getUsers_id(), $value, 'canceled');
                    return true;
                } elseif ($new_status == "success") {
                    // Notify successful add funds
                    self::transactionNotification($obj->manualAddFundsTransferFromUserId, $wallet->getUsers_id(), $value, 'success');
                    return self::transferBalance($obj->manualAddFundsTransferFromUserId, $wallet->getUsers_id(), $value);
                }
            } elseif ($oldStatus == "success") {
                // Get the money back on cancel
                return self::transferBalance($wallet->getUsers_id(), $obj->manualAddFundsTransferFromUserId, $value);
            } elseif ($oldStatus == "canceled") {
                if ($new_status == "pending") {
                    // Do nothing
                    return true;
                } elseif ($new_status == "success") {
                    // Notify success on manual add funds
                    self::transactionNotification($obj->manualAddFundsTransferFromUserId, $wallet->getUsers_id(), $value, 'success');
                    return self::transferBalance($obj->manualAddFundsTransferFromUserId, $wallet->getUsers_id(), $value);
                }
            }
        }

        // Default return if no status change occurs
        return true;
    }


    public static function getUserBalance($users_id = 0)
    {
        if (empty($users_id)) {
            $users_id = User::getId();
        }
        if (empty($users_id)) {
            return 0;
        }
        $wallet = self::getWallet($users_id);
        return $wallet->getBalance();
    }

    public function getFooterCode()
    {
        global $global;
        $obj = $this->getDataObject();
        $js = "";
        $js .= "<script src=\"" . getURL('plugin/YPTWallet/script.js') . "\"></script>";

        return $js;
    }

    static function setAddFundsSuccessRedirectURL($url)
    {
        _session_start();
        $_SESSION['addFunds_Success'] = $url;
    }

    static function getAddFundsSuccessRedirectURL()
    {
        return @$_SESSION['addFunds_Success'];
    }

    static function setAddFundsSuccessRedirectToVideo($videos_id)
    {
        self::setAddFundsSuccessRedirectURL(getRedirectToVideo($videos_id));
    }

    public static function showAdminMessage()
    {
        global $global;
        if (User::isAdmin()) {
            if (empty($global['getWalletConfigurationHTMLAdminMessageShowed'])) {
                echo '<div class="alert alert-info" role="alert">
                    <i class="fa fa-info-circle"></i>
                    <strong>Admin Notice:</strong> This message is visible only to administrators.
                </div>';
                $global['getWalletConfigurationHTMLAdminMessageShowed'] = 1;
            }
        }
    }

    public function getWalletConfigurationHTML($users_id, $wallet, $walletDataObject)
    {
        global $global;
        include_once $global['systemRootPath'] . 'plugin/YPTWallet/getWalletConfigurationHTML.php';
    }

    static function setLogInfo($wallet_log_id, $information)
    {
        if (!is_array($wallet_log_id)) {
            $wallet_log_id = array($wallet_log_id);
        }
        foreach ($wallet_log_id as $id) {
            $w = new WalletLog($id);
            $w->setInformation($information);
            $w->save();
        }
    }

    static function setLogDescription($wallet_log_id, $description)
    {
        if (!is_array($wallet_log_id)) {
            $wallet_log_id = array($wallet_log_id);
        }
        foreach ($wallet_log_id as $id) {
            $w = new WalletLog($id);
            $w->setDescription($description);
            $w->save();
        }
    }


    public function getPluginMenu()
    {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/YPTWallet/pluginMenu.html';
        return file_get_contents($filename);
    }


    function getPermissionsOptions()
    {
        $permissions = array();
        $permissions[] = new PluginPermissionOption(YPTWallet::PERMISSION_CAN_SEE_WALLET, __("Wallet"), __("Can see wallet"), 'YPTWallet');
        return $permissions;
    }

    static function canSeeWallet()
    {

        $obj = AVideoPlugin::getDataObjectIfEnabled('YPTWallet');
        if (!empty($obj)) {
            if ($obj->showWalletOnlyToAdmin) {
                return User::isAdmin() || Permissions::hasPermission(YPTWallet::PERMISSION_CAN_SEE_WALLET, 'YPTWallet');
            }
            return true;
        }
        return false;
    }

    static function setDonationNotificationURL($users_id, $url)
    {
        // Sanitize the URL string for safe database storage
        $url = trim($url);

        // Remove any null bytes and control characters that could cause issues
        $url = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $url);

        // Reject SSRF-unsafe URLs (loopback, RFC1918, cloud metadata, etc.) before storing
        if (!empty($url) && !isSSRFSafeURL($url)) {
            _error_log("setDonationNotificationURL: rejected SSRF-unsafe URL for user {$users_id}", AVideoLog::$SECURITY);
            return false;
        }

        // HTML encode any special characters to prevent XSS when displayed
        $url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        // Limit length to prevent database issues
        if (strlen($url) > 2048) {
            _error_log("URL too long. Maximum 2048 characters allowed");
            return false;
        }

        $user = new User($users_id);
        return $user->addExternalOptions('donation_notification_url', $url);
    }

    static function getDonationNotificationURL($users_id)
    {
        $user = new User($users_id);
        return $user->getExternalOptions('donation_notification_url');
    }


    public function afterDonation($from_users_id, $how_much, $videos_id, $users_id, $extraParameters)
    {
        $extraParameters = object_to_array($extraParameters);
        $donation_notification_url = self::getDonationNotificationURL($users_id);
        $webhookSecret = self::getDonationNotificationSecret($users_id); // Get user's secret

        $obj = AVideoPlugin::getObjectData('YPTWallet');

        $data = array(
            'from_users_id' => $from_users_id,
            'from_users_name' => User::getNameIdentificationById($from_users_id),
            'currency' => $obj->currency,
            'how_much_human' => YPTWallet::formatCurrency($how_much),
            'how_much' => $how_much,
            'message' => $extraParameters['message'] ?? '',
            'videos_id' => $videos_id,
            'users_id' => $users_id,
            'time' => time(),
            'extraParameters' => $extraParameters
        );

        $resolvedIP = null;
        if (!empty($donation_notification_url) && isSSRFSafeURL($donation_notification_url, $resolvedIP)) {
            _error_log("Sending donation notification via POST to URL: {$donation_notification_url} for user ID: {$users_id}");

            // Create POST data string
            $postData = http_build_query($data);

            // Generate signature using user's webhook secret
            $signature = hash_hmac('sha256', $postData, $webhookSecret);

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $donation_notification_url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 1);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            // Disable redirect following to prevent 307-based SSRF bypass
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_USERAGENT, getSelfUserAgent());

            // Pin DNS to the IP resolved by isSSRFSafeURL to prevent DNS rebinding
            $parsedWebhookURL = parse_url($donation_notification_url);
            $webhookHost = $parsedWebhookURL['host'] ?? '';
            $webhookPort = $parsedWebhookURL['port'] ?? (($parsedWebhookURL['scheme'] ?? 'http') === 'https' ? 443 : 80);
            if (!empty($resolvedIP) && !empty($webhookHost)) {
                curl_setopt($ch, CURLOPT_RESOLVE, ["{$webhookHost}:{$webhookPort}:{$resolvedIP}"]);
            }

            // Add signature to headers
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/x-www-form-urlencoded',
                'X-Webhook-Signature: sha256=' . $signature,
                'X-Webhook-Timestamp: ' . $data['time']
            ));

            // Silent execution
            ob_start();
            curl_exec($ch);
            ob_end_clean();
            curl_close($ch);
        } else {
            _error_log("Donation notification URL is not set or invalid for user ID: {$users_id} " . json_encode($data));
        }
    }

    /**
     * Generate a cryptographically secure random string.
     * @param int $length
     * @return string
     */
    private static function generateRandomString($length = 32)
    {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($length / 2));
        } elseif (function_exists('openssl_random_pseudo_bytes')) {
            return bin2hex(openssl_random_pseudo_bytes($length / 2));
        } else {
            // fallback (not cryptographically secure)
            return substr(str_shuffle(str_repeat('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', $length)), 0, $length);
        }
    }

    static function setDonationNotificationSecret($users_id, $secret = null)
    {
        // If no secret provided, generate a new one
        if (empty($secret)) {
            $secret = self::generateRandomString(32);
        }

        // Sanitize the secret
        $secret = trim($secret);

        // Limit length for database safety
        if (strlen($secret) > 255) {
            _error_log("Webhook secret too long. Maximum 255 characters allowed");
            return false;
        }

        // Remove any dangerous characters
        $secret = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $secret);

        $user = new User($users_id);
        return $user->addExternalOptions('donation_notification_secret', $secret);
    }

    static function getDonationNotificationSecret($users_id)
    {
        $user = new User($users_id);
        $secret = $user->getExternalOptions('donation_notification_secret');

        // If no secret exists, generate one
        if (empty($secret)) {
            $secret = self::generateRandomString(32);
            self::setDonationNotificationSecret($users_id, $secret);
        }

        return $secret;
    }

    static function regenerateDonationNotificationSecret($users_id)
    {
        $newSecret = self::generateRandomString(32);
        return self::setDonationNotificationSecret($users_id, $newSecret);
    }

    /**
     * Given a plan's how_many_days value, returns a stdClass with
     * provider-specific frequency/interval fields so all payment
     * plugins stay in sync automatically.
     *
     * Properties returned:
     *   ->dateExpr         — strtotime expression: '1 year' | '1 month' | 'N days'
     *   ->paypalFrequency  — PayPal frequency string: 'Year' | 'Month' | 'Day'
     *   ->paypalInterval   — PayPal interval count
     *   ->stripeFrequency  — Stripe interval: 'year' | 'month' | 'day'
     *   ->stripeInterval   — Stripe interval_count
     *   ->razorpayPeriod   — RazorPay period: 'yearly' | 'monthly' | 'daily'
     *   ->razorpayInterval — RazorPay interval count
     *   ->authnetUnit      — AuthorizeNet unit: 'months' | 'days'
     *   ->authnetInterval  — AuthorizeNet interval count (365 days → 12 months)
     *
     * @param  int    $howManyDays
     * @return stdClass
     */
    public static function getBillingInterval($howManyDays)
    {
        $howManyDays = (int)$howManyDays;
        $obj = new stdClass();
        if ($howManyDays === 365) {
            $obj->dateExpr         = '1 year';
            $obj->paypalFrequency  = 'Year';
            $obj->paypalInterval   = 1;
            $obj->stripeFrequency  = 'year';
            $obj->stripeInterval   = 1;
            $obj->razorpayPeriod   = 'yearly';
            $obj->razorpayInterval = 1;
            $obj->authnetUnit      = 'months'; // ARB does not support 'years'; 12 months = 1 year
            $obj->authnetInterval  = 12;
        } elseif ($howManyDays === 30) {
            $obj->dateExpr         = '1 month';
            $obj->paypalFrequency  = 'Month';
            $obj->paypalInterval   = 1;
            $obj->stripeFrequency  = 'month';
            $obj->stripeInterval   = 1;
            $obj->razorpayPeriod   = 'monthly';
            $obj->razorpayInterval = 1;
            $obj->authnetUnit      = 'months';
            $obj->authnetInterval  = 1;
        } else {
            $obj->dateExpr         = $howManyDays . ' days';
            $obj->paypalFrequency  = 'Day';
            $obj->paypalInterval   = $howManyDays;
            $obj->stripeFrequency  = 'day';
            $obj->stripeInterval   = $howManyDays;
            $obj->razorpayPeriod   = 'daily';
            $obj->razorpayInterval = $howManyDays;
            $obj->authnetUnit      = 'days';
            $obj->authnetInterval  = $howManyDays;
        }
        return $obj;
    }
}
