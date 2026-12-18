<?php

/**
 * Age verification ("age gate") for the whole site or for the categories marked as age-restricted.
 *
 * Settings live in CustomizeAdvanced (ageVerification*). With the default mode (disabled) every method
 * returns the "no restriction" answer without touching the database, so nothing changes for sites that
 * do not use the feature.
 *
 * - Categories mode: videos of an age-restricted category (or of any of its subcategories) stay in the site
 *   listings, searches and category lists, with blurred thumbnails and no hover preview until the viewer is
 *   verified (blurRestrictedImages()); opening one shows the gate page (view/ageVerification/gatePage.php).
 *   Only the API leaves them out of its lists, unless the call asks for them (ignoreAgeVerification).
 * - Site mode: every page shows the gate over the content until the viewer is verified; listings are
 *   not filtered.
 *
 * The verification is a self-declaration (date of birth or an "I am N or older" button), the same kind
 * used by large video sites. A signed-in viewer with a birth date in the profile is verified from that
 * date and cannot override it; the "login" method only accepts that profile date.
 */
class AgeVerification
{
    const MODE_DISABLED = 'disabled';
    const MODE_CATEGORIES = 'categories';
    const MODE_SITE = 'site';

    const METHOD_BIRTHDATE = 'birthdate';
    const METHOD_CONFIRM = 'confirm';
    const METHOD_LOGIN = 'login';
    const METHOD_DIDIT = 'didit';

    const STATUS_VERIFIED = 'verified';
    const STATUS_REQUIRED = 'required';
    const STATUS_DENIED = 'denied';

    const CONTEXT_SITE = 'site';
    const CONTEXT_VIDEO = 'video';
    const CONTEXT_CATEGORY = 'category';
    const CONTEXT_LIVE = 'live';
    const CONTEXT_KIDS = 'kids';

    const COOKIE_VERIFIED = 'avideoAgeVerified';
    const COOKIE_DENIED = 'avideoAgeDenied';

    const DEFAULT_MINIMUM_AGE = 18;
    const DEFAULT_REMEMBER_DAYS = 30;
    const MAXIMUM_AGE_IN_YEARS = 120;
    const KIDS_MODE_MINIMUM_AGE = 14;

    /** API request parameter: list age-restricted videos too, flagged, so the app shows its own age check. */
    const API_PARAMETER_IGNORE = 'ignoreAgeVerification';

    /** Query parameter added to the image URLs of a restricted video; view/css/ageVerification.css blurs them. */
    const BLUR_PARAMETER = 'ageGate';

    private static $settings = null;
    private static $loadingSettings = false;
    /** Site listings keep the restricted videos (blurred); plugin/API/API.php sets it on every call. */
    private static $includeRestrictedInListings = true;
    private static $restrictedFilenames = null;
    private static $restrictedFilenamesIdentity = null;
    private static $blurThumbnailsInJson = false;
    private static $status = null;
    private static $statusIdentity = null;
    private static $restrictedCategoriesIds = null;
    private static $installed = null;
    private static $computingStatus = false;
    private static $assetsPrinted = false;

    public static function getModes()
    {
        return [
            self::MODE_DISABLED => __('Disabled'),
            self::MODE_CATEGORIES => __('Only in the categories marked as age-restricted'),
            self::MODE_SITE => __('Whole site'),
        ];
    }

    public static function getMethods()
    {
        return [
            self::METHOD_BIRTHDATE => __('Date of birth'),
            self::METHOD_CONFIRM => __('Confirmation button (I am 18 or older)'),
            self::METHOD_LOGIN => __('Sign in with a birth date in the profile'),
        ];
    }

    /**
     * Normalized settings. Read only when CustomizeAdvanced is enabled: the gate hooks live in that plugin,
     * so a disabled plugin must not hide content it cannot unlock.
     */
    public static function getSettings()
    {
        if (self::$settings === null) {
            if (self::$loadingSettings) {
                // Reading the CustomizeAdvanced settings can build a cache key (Cache::getCacheDir()) that asks for
                // these settings again; without this the request recursed until the server ran out of memory.
                return self::getDefaultSettings();
            }
            self::$loadingSettings = true;
            try {
                self::$settings = self::loadSettings();
            } finally {
                self::$loadingSettings = false;
            }
        }
        return self::$settings;
    }

    private static function getDefaultSettings()
    {
        $settings = new stdClass();
        $settings->mode = self::MODE_DISABLED;
        $settings->method = self::METHOD_BIRTHDATE;
        $settings->minimumAge = self::DEFAULT_MINIMUM_AGE;
        $settings->rememberDays = self::DEFAULT_REMEMBER_DAYS;
        $settings->message = '';
        $settings->exitURL = '';
        $settings->diditEnabled = false;
        return $settings;
    }

    private static function loadSettings()
    {
        $settings = self::getDefaultSettings();

        if (!class_exists('AVideoPlugin')) {
            return $settings;
        }
        $obj = AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced');
        if (empty($obj)) {
            return $settings;
        }
        $mode = (string) self::getSettingValue($obj, 'ageVerificationMode');
        if (array_key_exists($mode, self::getModesKeys())) {
            $settings->mode = $mode;
        }
        $method = self::getSettingValue($obj, 'ageVerificationMethod');
        if (in_array($method, [self::METHOD_BIRTHDATE, self::METHOD_CONFIRM, self::METHOD_LOGIN], true)) {
            $settings->method = $method;
        }
        if (!empty($obj->ageVerificationDiditEnabled)) {
            $settings->method = self::METHOD_DIDIT;
            $settings->diditEnabled = true;
        }
        $minimumAge = intval(self::getSettingValue($obj, 'ageVerificationMinimumAge'));
        if ($minimumAge > 0 && $minimumAge < self::MAXIMUM_AGE_IN_YEARS) {
            $settings->minimumAge = $minimumAge;
        }
        if ($settings->method === self::METHOD_DIDIT) {
            $settings->minimumAge = max(18, $settings->minimumAge);
        }
        $rememberDays = self::getSettingValue($obj, 'ageVerificationRememberDays');
        if (is_numeric($rememberDays) && intval($rememberDays) >= 0) {
            $settings->rememberDays = intval($rememberDays);
        }
        $settings->message = trim((string) self::getSettingValue($obj, 'ageVerificationMessage'));
        $exitURL = trim((string) self::getSettingValue($obj, 'ageVerificationExitURL'));
        if ($exitURL !== '' && preg_match('/^https?:\/\//i', $exitURL) && isValidURL($exitURL)) {
            $settings->exitURL = $exitURL;
        }
        return $settings;
    }

    private static function getModesKeys()
    {
        return [self::MODE_DISABLED => 1, self::MODE_CATEGORIES => 1, self::MODE_SITE => 1];
    }

    /** Plugin settings may be stored as the bare value or as the {type, value} select object. */
    private static function getSettingValue($obj, $name)
    {
        if (!isset($obj->$name)) {
            return null;
        }
        $value = $obj->$name;
        if (is_object($value)) {
            return property_exists($value, 'value') ? $value->value : null;
        }
        return $value;
    }

    public static function getMode()
    {
        return self::getSettings()->mode;
    }

    public static function isEnabled()
    {
        return self::getMode() !== self::MODE_DISABLED;
    }

    public static function isSiteWide()
    {
        return self::getMode() === self::MODE_SITE;
    }

    /** The categories.age_restricted column exists (the v30.4 migration ran). */
    public static function isInstalled()
    {
        if (self::$installed === null) {
            $res = sqlDAL::readSql("SHOW COLUMNS FROM `categories` LIKE 'age_restricted'");
            self::$installed = !empty($res) && sqlDAL::num_rows($res) > 0;
            if (!empty($res)) {
                sqlDAL::close($res);
            }
        }
        return self::$installed;
    }

    public static function resetCache()
    {
        self::$settings = null;
        self::$status = null;
        self::$restrictedCategoriesIds = null;
        self::$restrictedFilenames = null;
        self::$restrictedFilenamesIdentity = null;
    }

    /**
     * verified, required or denied for the current viewer.
     */
    public static function getStatus()
    {
        if (self::$computingStatus) {
            // A cache key built while the status is being computed must not recurse.
            return self::STATUS_VERIFIED;
        }
        // Authentication can finish after the first cache key is built (remember-me/API login).
        $identity = [$_SESSION['user']['id'] ?? 0, $_SESSION['user']['isAdmin'] ?? 0, $_SESSION['user']['birth_date'] ?? ''];
        if (self::$status !== null && self::$statusIdentity === $identity) {
            return self::$status;
        }
        self::$computingStatus = true;
        try {
            self::$status = self::computeStatus();
        } catch (\Throwable $th) {
            _error_log('AgeVerification::getStatus ' . $th->getMessage(), AVideoLog::$ERROR);
            self::$status = self::STATUS_REQUIRED;
        }
        self::$computingStatus = false;
        self::$statusIdentity = [$_SESSION['user']['id'] ?? 0, $_SESSION['user']['isAdmin'] ?? 0, $_SESSION['user']['birth_date'] ?? ''];
        return self::$status;
    }

    private static function computeStatus()
    {
        $settings = self::getSettings();
        if ($settings->mode === self::MODE_DISABLED || isCommandLineInterface()) {
            return self::STATUS_VERIFIED;
        }
        if (User::isAdmin()) {
            return self::STATUS_VERIFIED;
        }
        if ($settings->method === self::METHOD_DIDIT) {
            global $global;
            require_once $global['systemRootPath'] . 'plugin/CustomizeAdvanced/AgeVerificationDidit.php';
            return AgeVerificationDidit::getStatus();
        }
        if (User::isLogged()) {
            $age = self::calculateAge(User::getBirthIfIsSet());
            if ($age !== null) {
                // The profile date is the answer for signed-in viewers; a cookie cannot override it.
                return $age >= $settings->minimumAge ? self::STATUS_VERIFIED : self::STATUS_DENIED;
            }
        }
        if ($settings->method === self::METHOD_LOGIN) {
            return self::STATUS_REQUIRED;
        }
        if (!empty($_COOKIE[self::COOKIE_DENIED])) {
            return self::STATUS_DENIED;
        }
        if (self::isVerifiedCookieValid(@$_COOKIE[self::COOKIE_VERIFIED], $settings->minimumAge, $settings->rememberDays)) {
            return self::STATUS_VERIFIED;
        }
        return self::STATUS_REQUIRED;
    }

    public static function isVerified()
    {
        return self::getStatus() === self::STATUS_VERIFIED;
    }

    public static function getVerifiedCookieValue($minimumAge, $time = null)
    {
        return intval($minimumAge) . ':' . intval($time === null ? time() : $time);
    }

    /** The cookie stores the minimum age it was given for and when, so raising the age asks again. */
    public static function isVerifiedCookieValid($value, $minimumAge, $rememberDays, $now = null)
    {
        if (!is_string($value) || !preg_match('/^(\d{1,3}):(\d{1,12})$/', $value, $matches)) {
            return false;
        }
        $now = $now === null ? time() : intval($now);
        $cookieAge = intval($matches[1]);
        $cookieTime = intval($matches[2]);
        if ($cookieAge < intval($minimumAge) || $cookieTime > $now + 300) {
            return false;
        }
        if (intval($rememberDays) > 0 && $cookieTime + intval($rememberDays) * 86400 < $now) {
            return false;
        }
        return true;
    }

    /**
     * Age in whole years for a Y-m-d (or Y/m/d) date, or null when the date is missing or invalid.
     */
    public static function calculateAge($birthDate, $now = null)
    {
        $date = self::parseBirthDate($birthDate, $now);
        if (empty($date)) {
            return null;
        }
        $today = new DateTime($now === null ? 'now' : '@' . intval($now));
        return $today->diff($date)->y;
    }

    /** DateTime of a valid, past, plausible birth date, or null. */
    public static function parseBirthDate($birthDate, $now = null)
    {
        if (!is_string($birthDate) || !preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', trim($birthDate), $matches)) {
            return null;
        }
        $year = intval($matches[1]);
        $month = intval($matches[2]);
        $day = intval($matches[3]);
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        $today = new DateTime($now === null ? 'now' : '@' . intval($now));
        $currentYear = intval($today->format('Y'));
        if ($year < $currentYear - self::MAXIMUM_AGE_IN_YEARS) {
            return null;
        }
        $date = DateTime::createFromFormat('!Y-n-j', "{$year}-{$month}-{$day}");
        if (empty($date) || $date > $today) {
            return null;
        }
        return $date;
    }

    /**
     * Ids of the age-restricted categories, including every subcategory of a restricted category.
     * @param array $rows categories rows with id, parentId and age_restricted
     */
    public static function computeRestrictedCategoriesIds(array $rows)
    {
        $parents = [];
        $marked = [];
        foreach ($rows as $row) {
            $id = intval($row['id']);
            $parents[$id] = intval($row['parentId']);
            if (!empty($row['age_restricted'])) {
                $marked[$id] = true;
            }
        }
        $restricted = [];
        foreach ($parents as $id => $parentId) {
            $current = $id;
            $visited = [];
            while ($current > 0 && empty($visited[$current])) {
                if (!empty($marked[$current])) {
                    $restricted[] = $id;
                    break;
                }
                $visited[$current] = true;
                $current = isset($parents[$current]) ? $parents[$current] : 0;
            }
        }
        sort($restricted);
        return $restricted;
    }

    public static function getRestrictedCategoriesIds()
    {
        if (self::$restrictedCategoriesIds !== null) {
            return self::$restrictedCategoriesIds;
        }
        self::$restrictedCategoriesIds = [];
        if (self::getMode() !== self::MODE_CATEGORIES || !self::isInstalled()) {
            return self::$restrictedCategoriesIds;
        }
        $res = sqlDAL::readSql("SELECT id, parentId, age_restricted FROM categories", '', [], true);
        if (empty($res)) {
            _error_log('AgeVerification::getRestrictedCategoriesIds could not read the categories', AVideoLog::$ERROR);
            return self::$restrictedCategoriesIds;
        }
        $rows = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        self::$restrictedCategoriesIds = self::computeRestrictedCategoriesIds($rows);
        return self::$restrictedCategoriesIds;
    }

    public static function isCategoryRestricted($categories_id)
    {
        $categories_id = intval($categories_id);
        if (empty($categories_id) || self::getMode() !== self::MODE_CATEGORIES) {
            return false;
        }
        return in_array($categories_id, self::getRestrictedCategoriesIds(), true);
    }

    /** Listings hide restricted content only in categories mode and only for viewers not verified. */
    private static function mustFilterListings()
    {
        return !self::$includeRestrictedInListings && self::getMode() === self::MODE_CATEGORIES && !self::isVerified();
    }

    /**
     * Keep age-restricted videos in the listings of this request (the default; the API passes false unless the call
     * sends "ignoreAgeVerification"). Only the listings change: the watch pages still ask, and each API row says
     * whether the viewer must confirm the age.
     */
    public static function setIncludeRestrictedInListings(bool $include)
    {
        self::$includeRestrictedInListings = $include;
    }

    public static function isIncludingRestrictedInListings()
    {
        return self::$includeRestrictedInListings;
    }

    /**
     * " AND ..." for a videos query; empty when nothing must be hidden. The viewer's own videos stay listed.
     */
    public static function getVideosSQLFilter($alias = 'v.')
    {
        if (!self::mustFilterListings()) {
            return '';
        }
        $ids = self::getRestrictedCategoriesIds();
        if (empty($ids)) {
            return '';
        }
        $alias = preg_replace('/[^a-z0-9_.]/i', '', $alias);
        $sql = " AND ({$alias}categories_id IS NULL OR {$alias}categories_id NOT IN (" . implode(',', array_map('intval', $ids)) . ")";
        $users_id = intval(User::getId());
        if (!empty($users_id)) {
            $sql .= " OR {$alias}users_id = {$users_id}";
        }
        return $sql . ") ";
    }

    /** " AND ..." for a categories query; empty when nothing must be hidden. */
    public static function getCategoriesSQLFilter($alias = 'c.')
    {
        if (!self::mustFilterListings()) {
            return '';
        }
        $ids = self::getRestrictedCategoriesIds();
        if (empty($ids)) {
            return '';
        }
        $alias = preg_replace('/[^a-z0-9_.]/i', '', $alias);
        return " AND {$alias}id NOT IN (" . implode(',', array_map('intval', $ids)) . ") ";
    }

    /** Apply the listing policy to rows resolved directly or read from a catalog cache. */
    public static function filterVideoRows(array $rows)
    {
        if (!self::mustFilterListings()) {
            return $rows;
        }
        return array_values(array_filter($rows, function ($row) {
            // Live placeholders have no filename and retain their separate listing contract.
            return empty($row['filename']) || empty(self::getVideoRowInfo($row)['ageVerificationRequired']);
        }));
    }

    /**
     * Part of the cache keys of pages and listings, so a verified and an unverified viewer never share
     * a cached copy. Empty when the feature is off, so the existing keys stay the same.
     */
    public static function getCacheKeySuffix($forImages = false)
    {
        if (!self::isEnabled()) {
            return '';
        }
        $settings = self::getSettings();
        $context = [$settings->mode, $settings->method, $settings->minimumAge, $settings->rememberDays,
            $settings->message, $settings->exitURL, self::getRestrictedCategoriesIds()];
        if ($settings->method === self::METHOD_DIDIT) {
            $context[] = !empty(AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced')->ageVerificationDiditSandbox);
        }
        return '_av' . self::getStatus() . '_' . md5(json_encode($context))
            . (self::$includeRestrictedInListings ? 'i' : '')
            . (self::$blurThumbnailsInJson ? 'b' : '')
            . ($forImages ? '_u' . intval(User::getId()) . '_j' . intval(isContentTypeJson()) : '');
    }

    /**
     * Whether a video row (with categories_id and users_id) is age-restricted and whether this viewer must still
     * confirm the age before playing it. Uses only the row, so it adds no query per video.
     * Empty when the feature is off, so API responses keep their previous shape.
     */
    public static function getVideoRowInfo($row)
    {
        if (!self::isEnabled()) {
            return [];
        }
        if (is_object($row)) {
            $row = (array) $row;
        }
        $info = [
            'ageRestricted' => false,
            'ageVerificationRequired' => false,
            'ageVerificationMinimumAge' => 0,
        ];
        if (!is_array($row)) {
            return $info;
        }
        $restricted = self::isSiteWide() || self::isCategoryRestricted(intval(@$row['categories_id']));
        if (!$restricted) {
            return $info;
        }
        $info['ageRestricted'] = true;
        $info['ageVerificationMinimumAge'] = intval(self::getSettings()->minimumAge);
        $users_id = intval(User::getId());
        $isOwner = !empty($users_id) && intval(@$row['users_id']) === $users_id;
        $info['ageVerificationRequired'] = !$isOwner && !self::isVerified();
        return $info;
    }

    /** Summary for API responses: the setting and this viewer's status. */
    public static function getAPIInfo()
    {
        $settings = self::getSettings();
        return [
            'enabled' => self::isEnabled(),
            'mode' => $settings->mode,
            'method' => $settings->method,
            'minimumAge' => intval($settings->minimumAge),
            'status' => self::getStatus(),
            // false only when this listing left age-restricted videos out
            'includesRestrictedVideos' => !self::mustFilterListings(),
        ];
    }

    public static function videoRequiresVerification($videos_id)
    {
        $videos_id = intval($videos_id);
        if (empty($videos_id) || !self::isEnabled() || self::isVerified()) {
            return false;
        }
        if (self::isSiteWide() && !User::getId()) {
            return true;
        }
        $video = Video::getVideoLight($videos_id);
        if (empty($video)) {
            return false;
        }
        if (!empty($video['users_id']) && intval($video['users_id']) === intval(User::getId())) {
            return false;
        }
        return self::isSiteWide() || self::isCategoryRestricted($video['categories_id']);
    }

    /** Shows the gate page and stops when the video needs a verification the viewer has not done. */
    public static function requireForVideo($videos_id)
    {
        // Site mode uses the footer overlay on watch pages too.
        if (self::isSiteWide() || !self::videoRequiresVerification($videos_id)) {
            return true;
        }
        $video = Video::getVideoLight($videos_id);
        self::showGatePage(self::CONTEXT_VIDEO, [
            'title' => empty($video['title']) ? '' : $video['title'],
            'image' => self::getVideoImage($video),
        ]);
        return false;
    }

    public static function requireForCategory($categories_id)
    {
        if (!self::isEnabled() || self::isVerified() || !self::isCategoryRestricted($categories_id)) {
            return true;
        }
        $category = Category::getCategory($categories_id);
        $image = '';
        if (!empty($category['id'])) {
            $background = Category::getCategoryBackgroundPath($category['id']);
            if (!empty($background['path']) && file_exists($background['path'])) {
                $image = $background['url'];
            }
        }
        self::showGatePage(self::CONTEXT_CATEGORY, [
            'title' => empty($category['name']) ? '' : __($category['name']),
            'image' => $image,
        ]);
        return false;
    }

    /** Category page (/cat/name or /c/id/name). */
    public static function requireForRequestedCategory()
    {
        if (self::getMode() !== self::MODE_CATEGORIES || self::isVerified()) {
            return true;
        }
        $category = false;
        if (!empty($_GET['catId'])) {
            $category = Category::getCategory(intval($_GET['catId']));
        }
        if (empty($category) && !empty($_GET['catName']) && is_string($_GET['catName'])) {
            $category = Category::getCategoryByName($_GET['catName']);
        }
        if (empty($category['id'])) {
            return true;
        }
        return self::requireForCategory($category['id']);
    }

    public static function requireForLive($users_id)
    {
        if (self::getMode() !== self::MODE_CATEGORIES || self::isVerified() || !class_exists('LiveTransmition')) {
            return true;
        }
        $users_id = intval($users_id);
        if (empty($users_id) || $users_id === intval(User::getId())) {
            return true;
        }
        $transmition = LiveTransmition::getFromDbByUser($users_id);
        if (empty($transmition['categories_id']) || !self::isCategoryRestricted($transmition['categories_id'])) {
            return true;
        }
        self::showGatePage(self::CONTEXT_LIVE, [
            'title' => empty($transmition['title']) ? '' : $transmition['title'],
            'image' => '',
        ]);
        return false;
    }

    private static function getVideoImage($video)
    {
        if (empty($video['filename'])) {
            return '';
        }
        $images = Video::getImageFromFilename($video['filename'], empty($video['type']) ? 'video' : $video['type']);
        if (!empty($images->poster) && !ImagesPlaceHolders::isDefaultImage($images->poster)) {
            return $images->poster;
        }
        return '';
    }

    public static function getExitURL($context)
    {
        $settings = self::getSettings();
        if (!empty($settings->exitURL)) {
            return $settings->exitURL;
        }
        if ($context === self::CONTEXT_SITE) {
            return 'https://www.google.com/';
        }
        return getHomePageURL();
    }

    public static function getLoginURL()
    {
        global $global;
        return addQueryStringParameter($global['webSiteRootURL'] . 'user', 'redirectUri', getSelfURI());
    }

    /**
     * Data for view/ageVerification/gateCard.php.
     */
    public static function getGateCardData($context, $options = [])
    {
        $settings = self::getSettings();
        $method = $settings->method;
        $minimumAge = $settings->minimumAge;
        $status = self::getStatus();
        $clientOnly = false;
        if ($context === self::CONTEXT_KIDS) {
            $method = self::METHOD_BIRTHDATE;
            $minimumAge = self::KIDS_MODE_MINIMUM_AGE;
            $status = self::STATUS_REQUIRED;
            $clientOnly = true;
        }
        $isLogged = User::isLogged();
        // "login": a signed-in viewer without a profile date gives it here and it is saved to the profile.
        $askBirthDate = $method === self::METHOD_BIRTHDATE || ($method === self::METHOD_LOGIN && $isLogged);
        $data = [
            'id' => 'avideoAgeGate' . ucfirst($context),
            'context' => $context,
            'method' => $method,
            'minimumAge' => $minimumAge,
            'status' => $status,
            'clientOnly' => $clientOnly,
            'askBirthDate' => $askBirthDate,
            'needsLogin' => in_array($method, [self::METHOD_LOGIN, self::METHOD_DIDIT], true) && !$isLogged,
            'didit' => $method === self::METHOD_DIDIT,
            'diditSandbox' => $method === self::METHOD_DIDIT && !empty(AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced')->ageVerificationDiditSandbox),
            // The default lifetime includes cacheExpirationTime(), so cached cards keep a usable token.
            'token' => $method === self::METHOD_DIDIT ? getToken() : '',
            'isLogged' => $isLogged,
            'subtitle' => '',
            'message' => '',
            'image' => '',
            'exitURL' => self::getExitURL($context),
            'loginURL' => self::getLoginURL(),
            'signUpURL' => self::getSignUpURL(),
            'dateOrder' => self::getDateFieldsOrder(),
            'rememberDays' => $settings->rememberDays,
            'endpoint' => self::getEndpointURL(),
            // Opened over a listing (getThumbnailGateHTML()): "Cancel" closes it instead of leaving the site
            'dismissible' => !empty($options['dismissible']),
        ];
        $data['subtitle'] = isset($options['title']) ? (string) $options['title'] : '';
        $data['image'] = isset($options['image']) ? (string) $options['image'] : '';
        $data['headline'] = self::getHeadline($context);
        if (!empty($settings->message) && $context !== self::CONTEXT_KIDS) {
            $data['message'] = $settings->message;
        } else {
            $data['message'] = self::getDefaultMessage($context, $minimumAge);
        }
        if ($method === self::METHOD_DIDIT) {
            global $global;
            $data['endpoint'] = $global['webSiteRootURL'] . 'plugin/CustomizeAdvanced/didit.json.php';
            if (empty($settings->message)) {
                $data['message'] = sprintf(__('You must be %d or older to view this content. Sign in, verify your age with a secure ID check, and return here to continue. Your verification result is saved to your account.'), $minimumAge);
            }
            if ($status === self::STATUS_DENIED && $isLogged) {
                require_once $global['systemRootPath'] . 'plugin/CustomizeAdvanced/AgeVerificationDidit.php';
                $data['deniedNotice'] = AgeVerificationDidit::getDeniedNotice();
            }
        }
        if (isset($options['minimumAge'])) {
            $data['minimumAge'] = intval($options['minimumAge']);
        }
        return $data;
    }

    private static function getHeadline($context)
    {
        switch ($context) {
            case self::CONTEXT_SITE:
                return __('This website contains age-restricted content');
            case self::CONTEXT_CATEGORY:
                return __('This category is age-restricted');
            case self::CONTEXT_LIVE:
                return __('This live stream is age-restricted');
            case self::CONTEXT_KIDS:
                return __('Turn off For Kids mode');
        }
        return __('This video is age-restricted');
    }

    private static function getDefaultMessage($context, $minimumAge)
    {
        if ($context === self::CONTEXT_KIDS) {
            return sprintf(__('You must be at least %d years old to turn off For Kids mode.'), $minimumAge);
        }
        if ($context === self::CONTEXT_SITE) {
            return sprintf(__('You must be %d or older to enter. By continuing you confirm that you are of legal age to view this content where you live.'), $minimumAge);
        }
        return sprintf(__('This content may be inappropriate for some viewers. You must be %d or older to watch it.'), $minimumAge);
    }

    /** en_US reads month/day/year; every other language reads day/month/year. */
    public static function getDateFieldsOrder()
    {
        $language = function_exists('getLanguage') ? (string) getLanguage() : '';
        if (preg_match('/^en([_-]US)?$/i', $language)) {
            return ['month', 'day', 'year'];
        }
        return ['day', 'month', 'year'];
    }

    public static function getMonthNames()
    {
        return [
            1 => __('January'), 2 => __('February'), 3 => __('March'), 4 => __('April'),
            5 => __('May'), 6 => __('June'), 7 => __('July'), 8 => __('August'),
            9 => __('September'), 10 => __('October'), 11 => __('November'), 12 => __('December'),
        ];
    }

    private static function getSignUpURL()
    {
        global $global;
        return $global['webSiteRootURL'] . 'signUp';
    }

    public static function getEndpointURL()
    {
        global $global;
        return $global['webSiteRootURL'] . 'objects/ageVerification.json.php';
    }

    public static function getCardHTML($context, $options = [])
    {
        global $global;
        $ageGate = self::getGateCardData($context, $options);
        $_ageGateMonths = self::getMonthNames();
        ob_start();
        include $global['systemRootPath'] . 'view/ageVerification/gateCard.php';
        return ob_get_clean();
    }

    /**
     * A JSON endpoint that only feeds a site page (e.g. plugin/Shorts/row.json.php) still marks the restricted images;
     * app/API JSON keeps them unchanged.
     */
    public static function setBlurThumbnailsInJson(bool $blur)
    {
        self::$blurThumbnailsInJson = $blur;
    }

    /** Site pages (not JSON/API) of categories mode show restricted videos blurred until the viewer is verified. */
    public static function mustBlurThumbnails()
    {
        return self::getMode() === self::MODE_CATEGORIES && (self::$blurThumbnailsInJson || !isContentTypeJson()) && !self::isVerified();
    }

    /** Memoize only requested filenames, scoped to the viewer; never load the whole restricted catalog. */
    private static function getRestrictedFilenames($filename)
    {
        $users_id = intval(User::getId());
        if (self::$restrictedFilenames === null || self::$restrictedFilenamesIdentity !== $users_id) {
            self::$restrictedFilenames = [];
            self::$restrictedFilenamesIdentity = $users_id;
        }
        if (array_key_exists($filename, self::$restrictedFilenames)) {
            return self::$restrictedFilenames;
        }
        self::$restrictedFilenames[$filename] = false;
        $ids = self::getRestrictedCategoriesIds();
        if (empty($ids)) {
            return self::$restrictedFilenames;
        }
        $sql = "SELECT filename FROM videos WHERE filename = ? AND categories_id IN (" . implode(',', array_map('intval', $ids)) . ")";
        $formats = 's';
        $values = [$filename];
        if (!empty($users_id)) {
            // The owner sees the own videos as they are
            $sql .= ' AND users_id <> ?';
            $formats .= 'i';
            $values[] = $users_id;
        }
        $res = sqlDAL::readSql($sql . ' LIMIT 1', $formats, $values, true);
        if ($res === false) {
            _error_log('AgeVerification::getRestrictedFilenames could not read the videos', AVideoLog::$ERROR);
            return self::$restrictedFilenames;
        }
        self::$restrictedFilenames[$filename] = !empty(sqlDAL::fetchAssoc($res));
        sqlDAL::close($res);
        return self::$restrictedFilenames;
    }

    /**
     * Images of Video::getImageFromFilename() for this viewer: a restricted video keeps its listing slot with every image
     * URL marked for the blur (BLUR_PARAMETER) and no animated preview. The shared images cache is never changed.
     * @param object|array $images
     */
    public static function blurRestrictedImages($images, $filename)
    {
        if (!is_object($images) || empty($filename) || !self::mustBlurThumbnails() || empty(self::getRestrictedFilenames($filename)[$filename])) {
            return $images;
        }
        $blurred = clone $images;
        foreach (get_object_vars($blurred) as $name => $value) {
            if (stripos($name, 'gif') !== false) {
                // thumbsGif / gifPortrait: no hover animation
                $blurred->$name = false;
            } elseif (is_string($value) && preg_match('/^https?:\/\//i', $value)) {
                $blurred->$name = self::addThumbnailBlurParameter($value);
            }
        }
        return $blurred;
    }

    private static function addThumbnailBlurParameter($url)
    {
        // Keep provider query names/encoding, explicit ports and fragments byte for byte.
        $parts = explode('#', $url, 2);
        $pattern = '/([?&])' . preg_quote(self::BLUR_PARAMETER, '/') . '(?:=[^&]*)?(?=&|$)/';
        $marked = preg_replace($pattern, '${1}' . self::BLUR_PARAMETER . '=1', $parts[0], -1, $count);
        if (!$count) {
            $separator = strpos($marked, '?') === false ? '?' : (in_array(substr($marked, -1), ['?', '&'], true) ? '' : '&');
            $marked .= $separator . self::BLUR_PARAMETER . '=1';
        }
        return $marked . (isset($parts[1]) ? '#' . $parts[1] : '');
    }

    /** Head code (CustomizeAdvanced::getHeadCode()): the blur rules, for the pages that may list restricted videos. */
    public static function getHeadHTML()
    {
        if (!self::mustBlurThumbnails()) {
            return '';
        }
        return '<link href="' . getURL('view/css/ageVerification.css') . '" rel="stylesheet" type="text/css" />';
    }

    /**
     * Footer code (CustomizeAdvanced::getFooterCode()): the gate that the "18+" badge of a blurred thumbnail opens over the
     * page (view/js/ageVerification.js adds the badges). Inert until clicked; cancel closes it, a confirmation reloads.
     */
    public static function getThumbnailGateHTML()
    {
        if (!self::mustBlurThumbnails()) {
            return '';
        }
        $minimumAge = intval(self::getSettings()->minimumAge);
        $esc = function ($value) {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        return self::getAssetsHTML()
            . '<template id="avideoAgeGateThumbnails"'
            . ' data-badge-age="' . $minimumAge . '+"'
            . ' data-badge-text="' . $esc(__('Confirm age')) . '"'
            . ' data-badge-label="' . $esc(sprintf(__('Age-restricted (%d+). Confirm your age to see it'), $minimumAge)) . '">'
            . '<div class="avideoAgeGate-overlay avideoAgeGate-overlay-thumbnails">'
            . self::getCardHTML(self::CONTEXT_VIDEO, ['dismissible' => true])
            . '</div></template>';
    }

    /** CSS and JS of the gate, printed once per page. */
    public static function getAssetsHTML()
    {
        if (self::$assetsPrinted) {
            return '';
        }
        self::$assetsPrinted = true;
        return '<link href="' . getURL('view/css/ageVerification.css') . '" rel="stylesheet" type="text/css" />'
            . '<script src="' . getURL('view/js/ageVerification.js') . '" type="text/javascript"></script>';
    }

    public static function showGatePage($context, $options = [])
    {
        global $global;
        if (isContentTypeJson()) {
            forbiddenPage(__('Age verification required'));
        }
        $ageGateCardHTML = self::getCardHTML($context, $options);
        $ageGateImage = isset($options['image']) ? (string) $options['image'] : '';
        include $global['systemRootPath'] . 'view/ageVerification/gatePage.php';
        exit;
    }

    /** Pages where the site-wide gate is not shown, so a viewer can still sign in or read the policies. */
    private static function isPageWithoutSiteGate()
    {
        if (isCommandLineInterface() || isContentTypeJson()) {
            return true;
        }
        $script = isset($_SERVER['SCRIPT_FILENAME']) ? basename($_SERVER['SCRIPT_FILENAME']) : '';
        $pages = ['user.php', 'signUp.php', 'userSignUp.php', 'userRecoverPass.php', 'recoverPass.php', 'userConfirmEmail.php', 'userVerifyEmail.php', 'help.php', 'about.php', 'policies.php', 'diditReturn.php'];
        return in_array($script, $pages, true);
    }

    /** Full-screen gate for the site mode, printed by CustomizeAdvanced::getFooterCode(). */
    public static function getSiteOverlayHTML()
    {
        if (!self::isSiteWide() || self::isVerified() || self::isPageWithoutSiteGate()) {
            return '';
        }
        // The owner exemption also applies to a watch/embed page in site mode.
        $videos_id = isVideo() ? getVideos_id() : 0;
        if ($videos_id && !self::videoRequiresVerification($videos_id)) {
            return '';
        }
        return self::getAssetsHTML()
            . '<div class="avideoAgeGate-overlay" id="avideoAgeGateOverlay">'
            . self::getCardHTML(self::CONTEXT_SITE)
            . '</div>';
    }

    /**
     * Handles the gate form (objects/ageVerification.json.php). Only the configured method is accepted.
     * @return array error, msg, status
     */
    public static function processVerificationRequest(array $input)
    {
        $response = ['error' => true, 'msg' => '', 'status' => self::getStatus()];
        if (!self::isEnabled()) {
            $response['error'] = false;
            $response['status'] = self::STATUS_VERIFIED;
            return $response;
        }
        if ($response['status'] === self::STATUS_VERIFIED) {
            $response['error'] = false;
            return $response;
        }
        if ($response['status'] === self::STATUS_DENIED) {
            $response['error'] = false;
            $response['msg'] = __('This content is not available to you.');
            return $response;
        }
        $settings = self::getSettings();
        if ($settings->method === self::METHOD_DIDIT) {
            $response['msg'] = __('Please use the secure ID check to verify your age.');
            return $response;
        }
        $isLogged = User::isLogged();
        if ($settings->method === self::METHOD_LOGIN && !$isLogged) {
            $response['msg'] = __('Sign in to confirm your age.');
            return $response;
        }
        if ($settings->method === self::METHOD_CONFIRM) {
            if (empty($input['confirm'])) {
                $response['msg'] = __('Please confirm your age to continue.');
                return $response;
            }
            self::setVerified($settings);
            $response['error'] = false;
            $response['status'] = self::STATUS_VERIFIED;
            return $response;
        }

        $birthDate = self::getBirthDateFromInput($input);
        $age = self::calculateAge($birthDate);
        if ($age === null) {
            $response['msg'] = __('Please enter a valid date of birth.');
            return $response;
        }
        if ($isLogged) {
            // Remember the date on the profile, as YouTube does, so other devices do not ask again.
            $saved = self::saveBirthDateOnProfile($birthDate);
            if (!$saved && $settings->method === self::METHOD_LOGIN) {
                // This method reads only the profile date, so without it the gate would ask again.
                $response['msg'] = __('We could not save your date of birth. Please try again.');
                return $response;
            }
        }
        if ($age < $settings->minimumAge) {
            self::setDenied();
            $response['error'] = false;
            $response['status'] = self::STATUS_DENIED;
            $response['msg'] = __('This content is not available to you.');
            return $response;
        }
        self::setVerified($settings);
        $response['error'] = false;
        $response['status'] = self::STATUS_VERIFIED;
        return $response;
    }

    public static function getBirthDateFromInput(array $input)
    {
        if (isset($input['birth_date_year'], $input['birth_date_month'], $input['birth_date_day'])) {
            return sprintf('%04d-%02d-%02d', intval($input['birth_date_year']), intval($input['birth_date_month']), intval($input['birth_date_day']));
        }
        if (isset($input['birth_date']) && is_string($input['birth_date'])) {
            return trim($input['birth_date']);
        }
        return '';
    }

    private static function saveBirthDateOnProfile($birthDate)
    {
        try {
            if (self::calculateAge(User::getBirthIfIsSet()) !== null) {
                return false; // never replace a date already in the profile
            }
            $user = new User(0);
            $user->loadSelfUser();
            $user->setBirth_date($birthDate);
            $saved = $user->save();
            User::updateSessionInfo();
            return !empty($saved);
        } catch (\Throwable $th) {
            _error_log('AgeVerification::saveBirthDateOnProfile ' . $th->getMessage(), AVideoLog::$ERROR);
        }
        return false;
    }

    private static function setVerified($settings)
    {
        $value = self::getVerifiedCookieValue($settings->minimumAge);
        if (empty($settings->rememberDays)) {
            _setSessionCookie(self::COOKIE_VERIFIED, $value);
        } else {
            _setcookie(self::COOKIE_VERIFIED, $value, time() + $settings->rememberDays * 86400);
        }
        self::resetCache();
    }

    /** An under-age answer locks the gate for the rest of the browser session. */
    private static function setDenied()
    {
        _setSessionCookie(self::COOKIE_DENIED, '1');
        self::resetCache();
    }
}
