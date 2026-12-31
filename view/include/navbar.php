<?php
$tTolerance = 0.2;
$tname = TimeLogStart(basename(__FILE__));
if (isInfiniteScroll()) {
    echo '<!-- navbar hidden line='.__LINE__.' -->';
    return '';
} else if (isset($_GET['noNavbar'])) {
    _session_start();
    if (!empty($_GET['noNavbar'])) {
        $_SESSION['noNavbar'] = 1;
    } else {
        $_SESSION['noNavbar'] = 0;
        $_SESSION['noNavbarClose'] = 0;
    }
} else {
    if (!isIframe()) {
        _session_start();
        unset($_SESSION['noNavbar']);
    }
}
include_once __DIR__ . '/phpRuntimeWarning.php';
TimeLogEnd($tname, __LINE__, $tTolerance);
if (!empty($_SESSION['noNavbar'])) {
    if (isset($_GET['noNavbarClose'])) {
        _session_start();
        if (!empty($_GET['noNavbar'])) {
            $_SESSION['noNavbarClose'] = 1;
        } else {
            $_SESSION['noNavbarClose'] = 0;
        }
    }
    if (empty($_SESSION['noNavbarClose'])) {
        //$actual_link = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        // PHP_SELF also carries PATH_INFO, decoded by the web server (GHSA-93fc-93xg-8863): link to the script itself.
        $actual_link = basename(!empty($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : $_SERVER['PHP_SELF']);
        $params = $_GET;
        unset($params['noNavbar']);
        $params['noNavbar'] = "0";
        $new_query_string = http_build_query($params);
?>
        <a href="<?php echo htmlspecialchars($actual_link . "?" . $new_query_string, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-default" style="position: absolute; right: 10px; top: 5px;"><i class="fas fa-bars"></i></a>
    <?php
    } else {
        echo '<style>body{padding-top:0;}</style>';
    }
    echo '<!-- navbar hidden line='.__LINE__.' -->';
    echo '<nav class="hidden" id="mainNavBar" style="display:none;"></nav>';
    return '';
}
TimeLogEnd($tname, __LINE__, $tTolerance);
if (!empty($advancedCustomUser->keepViewerOnChannel)) {
    if (!empty($_GET['channelName'])) {
        _session_start();
        $_SESSION['channelName'] = $_GET['channelName'];
    }
    if (!empty($_GET['leaveChannel'])) {
        _session_start();
        unset($_SESSION['channelName']);
    }
}
//_session_write_close();
global $includeDefaultNavBar, $global, $config, $advancedCustom, $advancedCustomUser;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/user.php';
require_once $global['systemRootPath'] . 'objects/category.php';
TimeLogEnd($tname, __LINE__, $tTolerance);
$_GET['parentsOnly'] = "1";
$lang = getLanguage();
$thisScriptFile = pathinfo($_SERVER["SCRIPT_FILENAME"]);
if (empty($sidebarStyle)) {
    $sidebarStyle = "";
}
$includeDefaultNavBar = true;
_ob_start();
TimeLogEnd($tname, __LINE__, $tTolerance);
echo AVideoPlugin::navBar();
TimeLogEnd($tname, __LINE__, $tTolerance);
if (!$includeDefaultNavBar) {
    echo '<!-- navbar hidden line='.__LINE__.' -->';
    return false;
}

if (!empty($_GET['avideoIframe']) && empty($_GET['ajaxLoad'])) { // comes from avideoModalIframe(url) javascript
    ?>
    <style>
        body,
        body>div.container-fluid>div.panel {
            padding: 0;
            margin: 0;
        }

        #mainFooter {
            display: none !important;
        }
    </style>
<?php
    echo '<!-- navbar hidden line='.__LINE__.' -->';
    return false;
}
?>
<link href="<?php echo getURL('view/css/navbar.css'); ?>" rel="stylesheet" type="text/css" />
<?php
if (isFirstPage()) {
    if (!empty($customizePluginDescription)) {
        echo "<span class='hidden metaDescription'>{$customizePluginDescription}</span>";
    } elseif (!empty($metaDescription)) {
        echo "<span class='hidden metaDescription'>{$metaDescription}</span>";
    }
}
TimeLogEnd($tname, __LINE__, $tTolerance);
if (!User::isLogged() && !empty($advancedCustomUser->userMustBeLoggedIn) && !empty($advancedCustomUser->userMustBeLoggedInCloseButtonURL)) {
    TimeLogEnd($tname, __LINE__, $tTolerance);
    include $global['systemRootPath'] . 'view/include/navbarCloseButton.php';
    TimeLogEnd($tname, __LINE__, $tTolerance);
} elseif (((empty($advancedCustomUser->userMustBeLoggedIn) && empty($advancedCustom->disableNavbar)) || $thisScriptFile["basename"] === "signUp.php" || $thisScriptFile["basename"] === "userRecoverPass.php") || User::isLogged()) {
    TimeLogEnd($tname, __LINE__, $tTolerance);
    $updateFiles = getUpdatesFilesArray();
?>
    <script class="doNotSepareteTag">
        // Footer helpers are not loaded yet; match inIframe(), including mainIframe.
        (function () {
            var mainFrame = false;
            if (window.self !== window.top) {
                try {
                    var frame = window.parent.document.querySelector('iframe');
                    mainFrame = frame && frame.id === 'mainIframe';
                } catch (e) {
                    mainFrame = false;
                }
            }
            var iframeParameter = new URL(window.location.href).searchParams.get('avideoIframe');
            var embedded = !mainFrame && (window.self !== window.top || (iframeParameter && iframeParameter !== '0'));
            // Read current preferences even when this HTML came from the page cache.
            // Below 992px the menu is a drawer over the content, so it starts closed.
            var menuOpen = /(?:^|;\s*)menuOpen=true(?:;|$)/.test(document.cookie) && window.innerWidth >= 992;
            var menuCompressed = /(?:^|;\s*)menuCompressed=true(?:;|$)/.test(document.cookie);
            document.body.classList.add('sidebarLayout');
            document.body.classList.remove('sidebarAnimating');
            document.body.classList.toggle('youtube', !embedded && menuOpen);
            document.body.classList.toggle('compressedMenu', document.body.classList.contains('youtube') && menuCompressed);
        }());
    </script>
    <style>
        .avideo-skip-link {
            position: fixed;
            top: 8px;
            left: -10000px;
            z-index: 100000;
            max-width: calc(100vw - 16px);
            min-height: 44px;
            padding: 12px 16px;
            box-sizing: border-box;
            overflow-wrap: anywhere;
            transition: none;
        }
        .avideo-skip-link:focus {
            left: 8px;
            background: CanvasText;
            color: Canvas;
            outline: 3px solid CanvasText;
            outline-offset: 2px;
            box-shadow: 0 0 0 3px Canvas;
            font-weight: bold;
        }
        .avideo-skip-target:focus {
            outline: none;
            scroll-margin-top: var(--navbar-height, 0px);
        }
    </style>
    <a class="avideo-skip-link" href="#main-content" hidden><?php echo htmlspecialchars(__('Skip to main content'), ENT_QUOTES, 'UTF-8'); ?></a>
    <script class="doNotSepareteTag">
        document.addEventListener('DOMContentLoaded', function () {
            var link = document.querySelector('.avideo-skip-link');
            var navbar = document.getElementById('mainNavBar');
            if (!link || !navbar) return;

            function isContent(element) {
                return (navbar.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING) &&
                    !element.closest('nav, #sidebar, footer, #mainFooter, .modal, [hidden], [inert], [aria-hidden="true"]') &&
                    element.getClientRects().length > 0 && getComputedStyle(element).visibility === 'visible';
            }

            var target = document.querySelector('main') || document.querySelector('[role="main"]');
            if (!target) {
                var containers = document.querySelectorAll('.container, .container-fluid, #mainContainer, .galleryDiscovery, .channel-layout');
                target = Array.from(containers).find(isContent);
                if (!target) return;
                target.setAttribute('role', 'main');
            } else if (!isContent(target)) {
                return;
            }

            if (!target.id) {
                var id = 'main-content';
                var suffix = 1;
                while (document.getElementById(id)) {
                    id = 'main-content-' + suffix++;
                }
                target.id = id;
            }
            target.setAttribute('tabindex', '-1');
            target.classList.add('avideo-skip-target');
            link.setAttribute('href', '#' + encodeURIComponent(target.id));
            document.body.prepend(link);
            link.hidden = false;
            var skipped = false;
            link.addEventListener('click', function (event) {
                event.preventDefault();
                target.focus({preventScroll: false});
                skipped = document.activeElement === target;
                target.scrollIntoView({block: 'start', behavior: 'instant'});
            });

            // Only bypass the home gallery controls immediately after using the skip link.
            if (document.querySelector('.galleryToolbar[data-home="1"]')) {
                target.addEventListener('blur', function () {
                    skipped = false;
                });
                target.addEventListener('keydown', function (event) {
                    if (!skipped || event.target !== target || event.key !== 'Tab' || event.shiftKey || event.altKey || event.ctrlKey || event.metaKey) return;
                    var videos = target.querySelectorAll('a[href*="/video/"], a[href*="?v="]');
                    var firstVideo = Array.from(videos).find(function (video) {
                        return video.tabIndex >= 0 && isContent(video);
                    });
                    if (firstVideo) {
                        firstVideo.focus();
                        if (document.activeElement === firstVideo) event.preventDefault();
                    }
                });
            }
        });
    </script>
    <nav class="navbar navbar-default navbar-fixed-top navbar-expand-lg navbar-light bg-light" id="mainNavBar" aria-label="<?php echo htmlspecialchars(__('Main menu'), ENT_QUOTES, 'UTF-8'); ?>">
        <ul class="items-container">
            <?php
            TimeLogEnd($tname, __LINE__, $tTolerance);
            echo getIncludeFileContent($global['systemRootPath'] . 'view/include/navbarMenuAndLogo.php', [], true);
            TimeLogEnd($tname, __LINE__, $tTolerance);
            if(!isBot()){
                echo getIncludeFileContent($global['systemRootPath'] . 'view/include/navbarSearch.php', [], true);
            }
            TimeLogEnd($tname, __LINE__, $tTolerance);
            ?>

            <li id="lastItemOnMenu">
                <button type="button" class="btn btn-default navbarScrollArrow navbarScrollPrevious" aria-label="<?php echo __('Previous'); ?>" aria-controls="myNavbar" hidden><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                <div class="pull-right" id="myNavbar">
                    <ul class="right-menus align-center" style="padding-left: 0;">
                        <?php
                        TimeLogEnd($tname, __LINE__, $tTolerance);
                        echo AVideoPlugin::getHTMLMenuRight();
                        TimeLogEnd($tname, __LINE__, $tTolerance);
                        include $global['systemRootPath'] . 'view/include/navbarLang.php';
                        TimeLogEnd($tname, __LINE__, $tTolerance);
                        include $global['systemRootPath'] . 'view/include/navbarRightSignIn.php';
                        TimeLogEnd($tname, __LINE__, $tTolerance);
                        ?>
                    </ul>
                </div>
                <button type="button" class="btn btn-default navbarScrollArrow navbarScrollNext" aria-label="<?php echo __('Next'); ?>" aria-controls="myNavbar" hidden><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
                <div class="pull-right">
                    <?php
                    TimeLogEnd($tname, __LINE__, $tTolerance);
                    echo getHamburgerButton('buttonMyNavbar', 'x');
                    TimeLogEnd($tname, __LINE__, $tTolerance);
                    ?>
                </div>
                <?php
                TimeLogEnd($tname, __LINE__, $tTolerance);
                include $global['systemRootPath'] . 'view/include/navbarRightProfile.php';
                TimeLogEnd($tname, __LINE__, $tTolerance);
                ?>
            </li>
        </ul>
        <?php
        TimeLogEnd($tname, __LINE__, $tTolerance);
        if (!isBot()) {
            $varsArray = array('sidebarStyle' => $sidebarStyle);
            $filePath = $global['systemRootPath'] . 'view/include/navbarSidebar.php';
            echo getIncludeFileContent($filePath, $varsArray, true);
            //echo getIncludeFileContent($filePath);
            //include $filePath;
        } else {
            echo '<!-- navbar sidebar skipped for bot -->';
        }
        TimeLogEnd($tname, __LINE__, $tTolerance);
        ?>
    </nav>
    <script src="<?php echo getURL('view/js/navbarLogged.js'); ?>" type="text/javascript"></script>
<?php
    if (!empty($advancedCustom->underMenuBarHTMLCode->value)) {
        echo $advancedCustom->underMenuBarHTMLCode->value;
    }
} elseif ($thisScriptFile["basename"] !== 'user.php' && empty($advancedCustom->disableNavbar)) {
}
TimeLogEnd($tname, __LINE__, $tTolerance);
echo '<!-- navBarAfter start -->', AVideoPlugin::navBarAfter(), '<!-- navBarAfter end -->';
TimeLogEnd($tname, __LINE__, $tTolerance);
unset($_GET['parentsOnly']);
?>
