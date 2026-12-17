<?php
CustomizeUser::autoIncludeBGAnimationFile();
if (empty($_GET['redirectUri'])) {
    if (!empty($_SERVER["HTTP_REFERER"])) {
        // if comes from the streamer domain
        if (preg_match('#^' . $global['webSiteRootURL'] . '#i', $_SERVER["HTTP_REFERER"]) === 1) {
            $_GET['redirectUri'] = $_SERVER["HTTP_REFERER"];
        }
    }
}
// Validate redirectUri for security - only allow safe redirect URLs
$safeRedirectUri = '';
if (!empty($_GET['redirectUri']) && isSafeRedirectURL($_GET['redirectUri'])) {
    $safeRedirectUri = $_GET['redirectUri'];
} else {
    $safeRedirectUri = $global['webSiteRootURL'];
}
if (empty($signUpURL)) {
    $signUpURL = "{$global['webSiteRootURL']}signUp";
    if (!empty($safeRedirectUri) && $safeRedirectUri !== $global['webSiteRootURL']) {
        $signUpURL = addQueryStringParameter($signUpURL, 'redirectUri', $safeRedirectUri);
    }
}
?>
<br>
<?php
if (empty($_COOKIE) && get_browser_name() !== 'Other (Unknown)') {
?>
    <div style="padding: 10px;">
        <div class="alert alert-warning">
            <h1><i class="fas fa-exclamation-circle"></i> <?php echo __("Login Alert"); ?></h1>
            <h2><?php echo __("Please Login in the window pop up"); ?></h2>
            <button class="btn btn-block btn-warning" onclick="openLoginWindow()"><i class="fas fa-sign-in-alt"></i> <?php echo __("Open pop-up Login window"); ?></button><br>
            <?php echo __("In case the login window does not open, check how do I disable the pop-up blocker in your browser"); ?>:<br>
            <a href="https://support.mozilla.org/en-US/kb/pop-blocker-settings-exceptions-troubleshooting" target="_blank">Mozilla Firefox</a><br>
            <a href="https://support.google.com/chrome/answer/95472" target="_blank">Google Chrome</a>
        </div>
    </div>
    <script>
        function openLoginWindow() {
            win = window.open('<?php echo $global['webSiteRootURL']; ?>user?redirectUri=<?php print urlencode($safeRedirectUri); ?>', 'Login Page', "width=640,height=480,scrollbars=no");
        }
        var win;
        openLoginWindow();
        var logintimer = setInterval(function() {
            if (win.closed) {
                clearInterval(logintimer);
                document.location = <?php echo json_encode($safeRedirectUri); ?>;
            }
        }, 1000);
        $(document).ready(function() {
            if (!win || win.closed || typeof win.closed == 'undefined') {
                //avideoAlert("<?php echo __("Sorry!"); ?>", "<?php echo __("In order to enjoy our login feature, you need to allow our pop-ups in your browser."); ?>", "error");
            }
        });
    </script>
<?php
    return false;
}
?>
<link href="<?php echo getURL('view/css/auth.css'); ?>" rel="stylesheet" type="text/css" />
<script src="<?php echo getURL('view/js/auth.js'); ?>"></script>
<?php
$login = AVideoPlugin::getLogin();
$loginIncludes = [];
$socialLogins = [];
foreach ($login as $value) {
    if (is_string($value) && file_exists($value)) { // it is a include path for a form
        $loginIncludes[] = $value;
    } elseif (is_array($value)) {
        $socialLogins[] = $value;
    }
}
$authUserLabel = !empty($advancedCustomUser->forceLoginToBeTheEmail) ? __("E-mail") : __("User");
$authStaticClass = isAVideoMobileApp() ? 'authStatic' : '';

$authRenderHeader = function ($showCloseButton) use ($advancedCustomUser, $config) {
    if (emptyHTML($advancedCustomUser->messageReplaceWelcomeBackLoginBox->value)) {
    ?>
        <img src="<?php echo getURL($config->getLogo()); ?>" alt="<?php echo htmlspecialchars($config->getWebSiteTitle(), ENT_QUOTES, 'UTF-8'); ?>" class="authLogo">
        <h2 class="authTitle"><?php echo __('Welcome back!'); ?></h2>
        <p class="authSubtitle"><?php echo __('Sign in to continue'); ?></p>
    <?php
    } else {
        echo $advancedCustomUser->messageReplaceWelcomeBackLoginBox->value;
    }
    if ($showCloseButton && !empty($advancedCustomUser->userMustBeLoggedInCloseButtonURL)) {
    ?>
        <div class="authClose">
            <a id="loginCloseButton" class="btn btn-default" href="<?php echo $advancedCustomUser->userMustBeLoggedInCloseButtonURL; ?>" aria-label="<?php echo __('Close'); ?>">
                <i class="fas fa-times"></i>
            </a>
        </div>
    <?php
    }
};

$authRenderSocialLogins = function () use ($socialLogins, $global) {
    if (empty($socialLogins)) {
        return;
    }
    ?>
    <div class="authSocial">
        <?php
        foreach ($socialLogins as $value) {
            $uid = uniqid();
            $oauthURL = "{$global['webSiteRootURL']}login?type={$value['parameters']->type}&redirectUri=" . ($_GET['redirectUri'] ?? "");
            $loginBtnLabel = "<span class=\"{$value['parameters']->icon}\"></span> {$value['parameters']->type}";
            if (!empty($value['dataObject']->buttonLabel)) {
                $loginBtnLabel = $value['dataObject']->buttonLabel;
            }
        ?>
            <div class="authSocialItem authAnimate">
                <button type="button" id="login<?php echo $uid; ?>" class="<?php echo $value['parameters']->class; ?>"><?php echo $loginBtnLabel; ?></button>
            </div>
            <script>
                $(document).ready(function() {
                    $('#login<?php echo $uid; ?>').click(function() {
                        modal.showPleaseWait();
                        if (typeof inIframe !== 'undefined' && inIframe()) {
                            var popup = window.open('<?php echo $oauthURL; ?>', 'loginYPT');
                            var popupTick = setInterval(function() {
                                if (popup.closed) {
                                    clearInterval(popupTick);
                                    console.log('window closed!');
                                    location.reload();
                                }
                            }, 500);
                        } else {
                            document.location = "<?php echo $oauthURL; ?>";
                        }
                    });
                });
            </script>
        <?php
        }
        ?>
    </div>
<?php
};
?>
<div class="loginPage authPage <?php echo $authStaticClass; ?>">
    <div class="authAurora" aria-hidden="true"></div>
    <?php
    if (empty($advancedCustomUser->disableNativeSignIn)) {
    ?>
        <div class="panel panel-default authCard" id="loginCard">
            <div class="panel-heading">
                <?php $authRenderHeader(true); ?>
            </div>
            <div class="panel-body">
                <form id="loginForm">
                    <input type="hidden" name="redirectUri" value="" />
                    <div class="form-group authField authAnimate">
                        <label class="control-label" for="inputUser"><?php echo $authUserLabel; ?></label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fas fa-user"></i></span>
                            <input id="inputUser" placeholder="<?php echo !empty($advancedCustomUser->forceLoginToBeTheEmail) ? "me@example.com" : __("User"); ?>" class="form-control" type="text" value="" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                        </div>
                    </div>

                    <div class="form-group authField authAnimate">
                        <label class="control-label" for="inputPassword"><?php echo __("Password"); ?></label>
                        <?php getInputPassword("inputPassword", 'class="form-control" autocomplete="current-password"'); ?>
                    </div>

                    <?php $captcha = User::getCaptchaForm(); ?>
                    <div class="form-group captcha authField authCaptcha" style="<?php echo User::isCaptchaNeed() ? "" : "display: none;" ?>" id="captchaForm">
                        <?php echo $captcha['content']; ?>
                    </div>

                    <div class="authOptions authAnimate">
                        <?php
                        if (empty($hideRememberMe) && !isAVideoMobileApp()) {
                        ?>
                            <div class="authRemember">
                                <div class="material-switch" data-toggle="tooltip" title="<?php echo __("Check this to stay signed in"); ?>">
                                    <input id="inputRememberMe" class="form-control sr-only" type="checkbox">
                                    <label for="inputRememberMe" class="label-success"></label>
                                </div>
                                <label for="inputRememberMe"><?php echo __("Remember me"); ?></label>
                            </div>
                        <?php
                        } else {
                            echo '<span></span>';
                        }
                        ?>
                        <button type="button" class="btn btn-link authLink" id="forgotPassword" data-toggle="tooltip" title="<?php echo __("Use this to recover your password"); ?>">
                            <?php echo __("I forgot my password"); ?>
                        </button>
                    </div>

                    <div class="authAnimate">
                        <button type="submit" class="btn btn-primary btn-block authSubmit" id="mainButton"><i class="fas fa-sign-in-alt"></i> <?php echo __("Sign in"); ?></button>
                    </div>
                </form>
                <?php
                if (!empty($socialLogins)) {
                ?>
                    <div class="authDivider authAnimate"><?php echo __('Or continue with'); ?></div>
                <?php
                    $authRenderSocialLogins();
                }
                ?>
            </div>
            <div class="panel-footer">
                <?php
                if (empty($advancedCustomUser->disableNativeSignUp)) {
                ?>
                    <div class="authAlt authAnimate">
                        <span><?php echo __("Are you new here?"); ?></span>
                        <a href="<?php echo $signUpURL; ?>" class="btn btn-default btn-sm" id="signUpLink"><i class="fas fa-user-plus"></i> <?php echo __("Sign up"); ?></a>
                    </div>
                <?php
                }
                if (!empty($_REQUEST['cancelUri']) && isSafeRedirectURL($_REQUEST['cancelUri'])) {
                ?>
                    <div class="authCancel authAnimate">
                        <a href="<?php echo htmlspecialchars($_REQUEST['cancelUri'], ENT_QUOTES | ENT_HTML5); ?>" class="btn btn-link btn-sm"><i class="fas fa-arrow-left"></i> <?php echo __("Cancel"); ?></a>
                    </div>
                <?php
                }
                ?>
            </div>
        </div>
    <?php
    }
    foreach ($loginIncludes as $value) {
        echo '<div class="authPluginForm">';
        include $value;
        echo '</div>';
    }
    if (!empty($advancedCustomUser->disableNativeSignIn) && !empty($socialLogins)) {
    ?>
        <div class="panel panel-default authCard" id="socialLoginCard">
            <?php
            if (empty($loginIncludes)) {
            ?>
                <div class="panel-heading">
                    <?php $authRenderHeader(true); ?>
                </div>
            <?php
            }
            ?>
            <div class="panel-body">
                <?php $authRenderSocialLogins(); ?>
            </div>
        </div>
    <?php
    }
    if (!empty($advancedCustomUser->messageToAppearBelowLoginBox->value)) {
        echo "<div class='alert alert-info'> <i class=\"fas fa-info-circle\"></i> ";
        echo $advancedCustomUser->messageToAppearBelowLoginBox->value;
        echo "</div>";
    }
    ?>
</div>
<script>
    function loginFormActive() {

    }

    function loginFormReset() {

    }
    $(document).ready(function() {
        <?php
        if (!empty($_GET['error'])) {
        ?>
            avideoAlert("<?php echo __("Sorry!"); ?>", <?php echo json_encode($_GET['error']); ?>, "error");
        <?php
        }
        ?>
        $('#loginForm').submit(function(evt) {
            evt.preventDefault();
            if (!$('#inputUser').val()) {
                avideoAlertError('<?php echo __('Please type your username'); ?>');
                return false;
            }
            if (!$('#inputPassword').val()) {
                avideoAlertError('<?php echo __('Please type your password'); ?>');
                return false;
            }
            <?php
            if (!empty($advancedCustomUser->forceLoginToBeTheEmail)) {
            ?>
                var email = $("#inputUser").val();
                if (!validateEmail(email) && email.toLowerCase() !== "admin") {
                    // if the user is admin, let it go
                    //avideoAlert("<?php echo __("Sorry!"); ?>", "<?php echo __("The username must be an email"); ?>", "error");
                    //return false;
                    avideoToastWarning('<?php echo __('This is not a valid email'); ?>');
                }
            <?php
            }
            ?>
            modal.showPleaseWait();
            loginFormActive();
            $.ajax({
                url: webSiteRootURL + 'objects/login.json.php',
                data: {
                    user: $('#inputUser').val(),
                    pass: $('#inputPassword').val(),
                    rememberme: $('#inputRememberMe').is(":checked"),
                    captcha: <?php echo empty($captcha['captchaText'])?"''":$captcha['captchaText']; ?>,
                    redirectUri: '<?php echo addslashes($safeRedirectUri); ?>'
                },
                type: 'post',
                success: async function(response) {
                    if (!response.isLogged) {
                        modal.hidePleaseWait();
                        if (typeof authShake === 'function') {
                            authShake('#loginCard');
                        }
                        if (response.error) {
                            avideoAlert("<?php echo __("Sorry!"); ?>", response.error, "error");
                        } else {
                            avideoAlert("<?php echo __("Sorry!"); ?>", "<?php echo __("Your user or password is wrong!"); ?>", "error");
                        }
                        if (response.isCaptchaNeed) {
                            <?php echo $captcha['btnReloadCapcha']; ?>
                            $('#captchaForm').slideDown();
                        }
                        loginFormReset();
                    } else {
                        var url = response.redirectUri;
                        if (inIframe()) {
                            url = addGetParam(url, 'PHPSESSID', response.PHPSESSID);
                        }
                        console.log('Login success', url);
                        await sendAVideoMobileMessage('saveSessionUser', {
                            site: webSiteRootURL,
                            user: $('#inputUser').val(),
                            pass: $('#inputPassword').val()
                        });
                        document.location = url;
                    }
                }
            });
        });
        $('#forgotPassword').click(function() {
            _forgotPass();
        });
    });
    <?php $captcha2 = User::getCaptchaForm(); ?>

    function _forgotPass() {
        var user = $('#inputUser').val();
        if (!user) {
            avideoAlert("<?php echo __("Sorry!"); ?>", "<?php echo __("You need to inform what is your user!"); ?>", "error");
            return false;
        }
        var capcha = <?php echo json_encode($captcha2['html']); ?>;
        var span = document.createElement("span");
        span.innerHTML = "<?php echo __("We will send you a link, to your e-mail, to recover your password!"); ?>" + capcha;
        swal({
            title: "<?php echo __("Are you sure?"); ?>",
            content: span,
            icon: "warning",
            buttons: true,
            dangerMode: true,
        }).then(function(willDelete) {
            console.log('forgotPassword', willDelete);
            if (willDelete) {
                modal.showPleaseWait();
                $.ajax({
                    url: webSiteRootURL+'objects/userRecoverPass.php',
                    data: {
                        "user": $('#inputUser').val(),
                        "captcha": <?php echo $captcha2['captchaText']; ?>
                    },
                    type: 'post',
                    success: function(response) {
                        if (response.error) {
                            avideoAlert("<?php echo __("Error"); ?>", response.error, "error");
                        } else {
                            avideoAlert("<?php echo __("E-mail sent"); ?>", "<?php echo __("We sent you an e-mail with instructions"); ?>", "success");
                        }
                        modal.hidePleaseWait();
                    }
                });
            }
        });
        eval(<?php echo json_encode($captcha2['script']); ?>);
    }
</script>
