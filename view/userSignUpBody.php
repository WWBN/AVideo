<?php
//$json_file = url_get_contents("{$global['webSiteRootURL']}plugin/CustomizeAdvanced/advancedCustom.json.php");
// convert the string to a json object
//$advancedCustom = _json_decode($json_file);
if (!empty($advancedCustomUser->disableNativeSignUp)) {
    forbiddenPage("Sign Up Disabled");
}

$agreement = AVideoPlugin::loadPluginIfEnabled("SignUpAgreement");

$redirectUri = getRedirectUri($global['webSiteRootURL']);
$siteRedirectUri = "{$global['webSiteRootURL']}user";
$siteRedirectUri = addQueryStringParameter($siteRedirectUri, 'redirectUri', $redirectUri);

if (isSafeRedirectURL(@$_GET['siteRedirectUri'])) {
    $siteRedirectUri = $_GET['siteRedirectUri'];
}

if (!empty($advancedCustomUser->afterSignUpGoToURL) && isSafeRedirectURL($advancedCustomUser->afterSignUpGoToURL)) {
    $loginURL = "{$global['webSiteRootURL']}user";
    $loginURL = addQueryStringParameter($loginURL, 'redirectUri', $advancedCustomUser->afterSignUpGoToURL);
    $loginURL = addQueryStringParameter($loginURL, 'comebackhere', 1);
    $siteRedirectUri = $loginURL;
}
$siteRedirectUri = addQueryStringParameter($siteRedirectUri, 'success', _($advancedCustomUser->signupWelcomeAlert));
?>
<link href="<?php echo getURL('view/css/auth.css'); ?>" rel="stylesheet" type="text/css" />
<script src="<?php echo getURL('view/js/auth.js'); ?>"></script>
<?php
// Name, User, E-mail and Phone fill rows of two; when they are odd the last one spans the row,
// so the two password fields always share a row.
$authShowEmail = empty($advancedCustomUser->forceLoginToBeTheEmail);
$authShowPhone = empty($advancedCustomUser->doNotShowPhoneOnSignup);
$authOddFields = ((2 + ($authShowEmail ? 1 : 0) + ($authShowPhone ? 1 : 0)) % 2) === 1;
$authLastIdentityField = $authShowPhone ? 'phone' : ($authShowEmail ? 'email' : 'user');
$authFullClass = function ($field) use ($authOddFields, $authLastIdentityField) {
    return ($authOddFields && $field === $authLastIdentityField) ? 'authFull' : '';
};
$authSignInURL = '';
if (!isAVideoMobileApp() && empty($global['isIframe'])) {
    $authSignInURL = "{$global['webSiteRootURL']}user";
    if (!empty($redirectUri) && $redirectUri !== $global['webSiteRootURL']) {
        $authSignInURL = addQueryStringParameter($authSignInURL, 'redirectUri', $redirectUri);
    }
}
?>
<div class="authPage authPageWide <?php echo isAVideoMobileApp() ? 'authStatic' : ''; ?>">
    <div class="authAurora" aria-hidden="true"></div>
    <div class="panel panel-default authCard" id="signUpCard">
        <div class="panel-heading">
            <img src="<?php echo getURL($config->getLogo()); ?>" alt="<?php echo htmlspecialchars($config->getWebSiteTitle(), ENT_QUOTES, 'UTF-8'); ?>" class="authLogo">
            <h2 class="authTitle"><?php echo __("Create your account"); ?></h2>
            <?php
            if (empty($advancedCustomUser->disableCompanySignUp)) {
            ?>
                <ul class="nav nav-pills authSegmented" id="signupNavTabs" role="tablist">
                    <li class="nav-item active" id="sinupBasic" role="presentation">
                        <a class="nav-link" href="#" role="tab" onclick="showCompanyFields(false); return false;">
                            <i class="fas fa-user"></i>
                            <?php echo __("Sign Up"); ?>
                        </a>
                    </li>
                    <li class="nav-item" id="sinupCompany" role="presentation">
                        <a class="nav-link" href="#" role="tab" onclick="showCompanyFields(true); return false;">
                            <i class="fas fa-building"></i>
                            <?php echo __("Company Sign Up"); ?>
                        </a>
                    </li>
                </ul>
            <?php
            }
            ?>
        </div>
        <div class="panel-body">
            <form id="updateUserForm" class="authGrid" novalidate>
                <?php
                if (!empty($advancedCustomUser->messageToAppearAboveSignUpBox->value)) {
                    echo '<div class="authMessage authAnimate">' . $advancedCustomUser->messageToAppearAboveSignUpBox->value . '</div>';
                }
                ?>
                <div class="form-group authField authAnimate">
                    <label class="control-label" for="inputName"><?php echo __("Name"); ?></label>
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fas fa-id-card"></i></span>
                        <input id="inputName" placeholder="<?php echo __("Name"); ?>" name="name" class="form-control" type="text" value="" autocomplete="name" required>
                    </div>
                </div>
                <div class="form-group authField authAnimate <?php echo $authFullClass('user'); ?>">
                    <label class="control-label" for="inputUser"><?php echo !empty($advancedCustomUser->forceLoginToBeTheEmail) ? __("E-mail") : __("User"); ?></label>
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fas <?php echo !empty($advancedCustomUser->forceLoginToBeTheEmail) ? 'fa-envelope' : 'fa-user'; ?>"></i></span>
                        <input id="inputUser" placeholder="<?php echo !empty($advancedCustomUser->forceLoginToBeTheEmail) ? "me@example.com" : __("User"); ?>" class="form-control" type="<?php echo empty($advancedCustomUser->forceLoginToBeTheEmail) ? "text" : "email"; ?>" value="" name="user" autocomplete="<?php echo empty($advancedCustomUser->forceLoginToBeTheEmail) ? "username" : "email"; ?>" autocapitalize="none" spellcheck="false" required>
                    </div>
                </div>
                <?php
                if ($authShowEmail) {
                ?>
                    <div class="form-group authField authAnimate <?php echo $authFullClass('email'); ?>">
                        <label class="control-label" for="inputEmail"><?php echo __("E-mail"); ?></label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fas fa-envelope"></i></span>
                            <input id="inputEmail" placeholder="<?php echo __("E-mail"); ?>" name="email" class="form-control" type="email" value="" autocomplete="email" autocapitalize="none" spellcheck="false" required>
                        </div>
                    </div>
                <?php
                }
                if ($authShowPhone) {
                ?>
                    <div class="form-group authField authAnimate <?php echo $authFullClass('phone'); ?>">
                        <label class="control-label" for="phone"><?php echo __("Phone"); ?></label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fas fa-phone"></i></span>
                            <input id="phone" placeholder="<?php echo __("Phone"); ?>" name="phone" class="form-control" type="tel" value="" autocomplete="tel">
                        </div>
                    </div>
                <?php
                }
                ?>
                <div class="form-group authField authAnimate">
                    <label class="control-label" for="inputPassword"><?php echo __("New Password"); ?></label>
                    <?php
                    getInputPassword("inputPassword", 'class="form-control" autocomplete="new-password" ', __("New Password"));
                    ?>
                    <div class="authStrength" data-auth-strength-for="inputPassword" data-level="0" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
                </div>
                <div class="form-group authField authAnimate">
                    <label class="control-label" for="inputPasswordConfirm"><?php echo __("Confirm New Password"); ?></label>
                    <?php
                    getInputPassword("inputPasswordConfirm", 'class="form-control" autocomplete="new-password" ', __("Confirm New Password"));
                    ?>
                </div>
                <?php
                if (empty($advancedCustomUser->disableCompanySignUp)) {
                    $extra_info_fields = Users_extra_info::getAllActive(0, true);
                    echo '<!-- Show CompanySignUp -->';
                    echo '<input id="is_company" name="is_company" type="hidden" value="0" >';
                } else {
                    $extra_info_fields = Users_extra_info::getAllActive();
                    echo '<!-- DO NOT Show CompanySignUp -->';
                }
                foreach ($extra_info_fields as $value) {
                    if (Users_extra_info::isCompanyOnlyField($value['status'])) {
                ?>
                        <div class="form-group authField companyField" style="display: none;">
                            <?php echo Users_extra_info::typeToHTML($value, 'control-label', 'inputGroupContainer'); ?>
                        </div>
                    <?php
                    } else {
                    ?>
                        <div class="form-group authField authFull authAnimate">
                            <?php echo Users_extra_info::typeToHTML($value, 'control-label', 'inputGroupContainer'); ?>
                        </div>
                <?php
                    }
                }
                if (!empty($agreement)) {
                    echo '<div class="authAgreement authAnimate">';
                    $agreement->getSignupCheckBox();
                    echo '</div>';
                }
                ?>
                <div class="form-group authField authCaptcha authFull authAnimate">
                    <?php $authCaptchaUid = uniqid('capcha_'); ?>
                    <label class="control-label" for="<?php echo $authCaptchaUid; ?>Text"><?php echo __("Type the code"); ?></label>
                    <div class="captcha">
                        <?php
                        $capcha = getCaptcha($authCaptchaUid);
                        echo $capcha['content'];
                        ?>
                    </div>
                </div>
            </form>
        </div>
        <div class="panel-footer">
            <div class="authAnimate">
                <button type="submit" form="updateUserForm" id="signUpButton" class="btn btn-primary btn-block authSubmit"><i class="fas fa-user-plus"></i> <?php echo __("Sign Up"); ?></button>
            </div>
            <?php
            if (!empty($authSignInURL)) {
            ?>
                <div class="authAlt authAnimate">
                    <span><?php echo __("Already have an account?"); ?></span>
                    <a href="<?php echo $authSignInURL; ?>" class="btn btn-default btn-sm" id="signInLink"><i class="fas fa-sign-in-alt"></i> <?php echo __("Sign in"); ?></a>
                </div>
            <?php
            }
            if (!empty($redirectUri)) {
            ?>
                <div class="authCancel authAnimate">
                    <?php
                    if (isAVideoMobileApp()) {
                    ?>
                        <button type="button" onclick="sendAVideoMobileMessage('pop', {title:'', description:''});" class="btn btn-link btn-sm"><i class="fas fa-times"></i> <?php echo __("Cancel"); ?></button>
                    <?php
                    } else {
                    ?>
                        <a href="<?php echo $redirectUri; ?>" class="btn btn-link btn-sm"><i class="fas fa-times"></i> <?php echo __("Cancel"); ?></a>
                    <?php
                    }
                    ?>
                </div>
            <?php
            }
            ?>
        </div>
    </div>
</div>
<script>
    function showCompanyFields(show) {
        $('#signupNavTabs .nav-item').removeClass('active');
        if (show) {
            $('#sinupCompany').addClass('active');
            $('.companyField').slideDown();
            $('#is_company').val(<?php echo User::$is_company_status_WAITINGAPPROVAL; ?>);
        } else {
            $('#sinupBasic').addClass('active');
            $('.companyField').slideUp();
            $('#is_company').val(0);
        }
    }

    function signUpShake() {
        if (typeof authShake === 'function') {
            authShake('#signUpCard');
        }
    }

    function validateSignupForm() {
        var errorFound = false;
        var errorClass = 'has-error';
        $('#updateUserForm .input-group, #updateUserForm .authField').removeClass(errorClass);
        $('#updateUserForm input').each(function() {
            console.log('found', $(this).attr('name'));
            if ($(this).prop('required') && $(this).is(":visible")) {
                if ($(this).attr('type') === 'checkbox') {
                    if (!$(this).is(':checked')) {
                        $(this).closest('.input-group').addClass(errorClass);
                        errorFound = __('Confirmation Required');
                        return false;
                    }
                } else {
                    console.log('is required', $(this).attr('name'));
                    if (empty($(this).val())) {
                        $(this).closest('.input-group, .authField').addClass(errorClass);
                        var label = $("label[for='" + $(this).attr('id') + "']").text();
                        if (!label) {
                            label = $(this).attr('name');
                        }
                        errorFound = label + ' ' + __('is required');
                        return false;
                    }
                }
            }
        });
        console.log(errorFound);
        if (errorFound) {
            signUpShake();
            avideoAlertError(errorFound);
            return false;
        }

        // Password doesn't match
        if (!$('#inputPassword').val().match(/[0-9a-z]+/i)) {
            $('#inputPassword').closest('.input-group').addClass(errorClass);
            signUpShake();
            avideoAlertError(__("Your password cannot be blank"));
            return false;
        }
        if (!checkIfPasswordsMatch()) {
            signUpShake();
            avideoAlertError(__("Your password does not match!"));
            return false;
        }
        if ($('#inputEmail').is(":visible") && !isEmailValid($('#inputEmail').val())) {
            if (!isEmailValid($('#inputUser').val())) {
                $('#inputEmail').closest('.input-group').addClass(errorClass);
                signUpShake();
                avideoAlertError(__("You must specify a valid email"));
                return false;
            }
        }
        if ($('#inputUser').attr('type') === 'email' && !isEmailValid($('#inputUser').val())) {
            $('#inputUser').closest('.input-group').addClass(errorClass);
            signUpShake();
            avideoAlertError(__("You must specify a valid email"));
            return false;
        }
        if (!$('#inputUser').val().match(/^[0-9a-z@._-]{3,}$/i) && !isEmailValid($('#inputUser').val())) {
            $('#inputUser').closest('.input-group').addClass(errorClass);
            signUpShake();
            avideoAlertError(__("Invalid username. Your username must be at least 3 characters long and can only contain letters, numbers, and symbols (@ . _ -). If you're trying to use an email, please ensure it's a valid email address."));
            return false;
        }
        return true;
    }

    function checkIfPasswordsMatch() {
        var errorClass = 'has-error';
        var inputPasswordConfirm = $('#inputPasswordConfirm').val();
        var inputPassword = $('#inputPassword').val();

        $('#inputPassword').closest('.input-group').removeClass(errorClass);
        $('#inputPasswordConfirm').closest('.input-group').removeClass(errorClass);
        $('#inputPasswordConfirm').closest('.input-group').removeClass('has-success');
        if (inputPasswordConfirm !== inputPassword) {
            $('#inputPassword').closest('.input-group').addClass(errorClass);
            $('#inputPasswordConfirm').closest('.input-group').addClass(errorClass);
            return false;
        }
        if (inputPasswordConfirm) {
            $('#inputPasswordConfirm').closest('.input-group').addClass('has-success');
        }
        return true;
    }

    $(document).ready(function() {
        $('#inputPassword, #inputPasswordConfirm').on('input', function() {
            checkIfPasswordsMatch();
        });
        passStrengthCheckInputKeyUp('#inputPassword');

        $('#updateUserForm').submit(function(evt) {
            evt.preventDefault();
            if (validateSignupForm()) {
                modal.showPleaseWait();
                $.ajax({
                    url: webSiteRootURL + 'objects/userCreate.json.php?PHPSESSID=<?php echo session_id(); ?>',
                    data: $('#updateUserForm').serialize(),
                    type: 'post',
                    success: function(response) {
                        avideoResponse(response);
                        if (!response.error) {
                            <?php
                            if (isAVideoMobileApp()) {
                                echo "sendAVideoMobileMessage('pop',  {title:'Success', description:''});";
                            } else {
                                echo "window.location.href = '{$siteRedirectUri}';";
                            }
                            ?>
                        } else {
                            modal.hidePleaseWait();
                        }
                    }
                });
                return false;
            }
        });
    });
</script>
