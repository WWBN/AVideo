
<?php
if (empty($advancedCustomUser->doNotShowRightProfile) && (User::isLogged() || empty($advancedCustomUser->signInOnRight))) {
    $tooltip = '';
    if (User::isLogged()) {
        $tooltip = 'data-toggle="tooltip" data-html="true" title="' . User::getNameIdentification() . ":: " . User::getMail() . '" data-placement="left"';
    } else {
        $tooltip = 'data-toggle="tooltip" data-html="true" title="' . __("Login") . '" data-placement="left"';
    }
    ?>
    <div class="navbar-header pull-right" id="navbarRightProfile" <?php echo $tooltip; ?> >
        <ul >
            <li class="rightProfile" >
                <div class="btn-group" id="rightProfileBtnGroup" >
                    <?php
                    if (User::isLogged()) {
                        ?>
                        <button type="button" class="btn btn-default dropdown-toggle navbar-btn pull-left btn-circle"  id="rightProfileButton" style="padding:0;" aria-haspopup="true" aria-expanded="false" onclick="toogleRightProfile();">
                            <img src="<?php echo User::getPhoto(); ?>"
                                 style="width: 32px; height: 32px; max-width: 32px;"
                                 class="img img-responsive img-circle" alt="User Photo"
                                 />
                        </button>
                        <script>
                            var rightProfileCloseTimer;
                            function toogleRightProfile(forceClose) {
                                var $group = $('#rightProfileBtnGroup');
                                if ((!$group.hasClass('open') || $group.hasClass('profileMenuClosing')) && forceClose !== true) {
                                    clearTimeout(rightProfileCloseTimer);
                                    $group.find('.openThemeOptionsUL').hide();
                                    $('#showThemeIframeDiv').stop(true, true).hide();
                                    // Entries enter one after the other (navbar.css .profileMenu)
                                    $group.find('.profileMenu > li').each(function (index) {
                                        this.style.setProperty('--profile-i', Math.min(index, 15));
                                    });
                                    $group.removeClass('profileMenuClosing').addClass('open');
                                    $('#rightProfileButton').attr('aria-expanded', 'true').focus();
                                    return;
                                }
                                if (!$group.hasClass('open') || $group.hasClass('profileMenuClosing')) {
                                    return;
                                }
                                $group.addClass('profileMenuClosing');
                                $('#rightProfileButton').attr('aria-expanded', 'false');
                                var finishClose = function () {
                                    $group.removeClass('open profileMenuClosing');
                                    $group.find('.openThemeOptionsUL').hide();
                                    $('#showThemeIframeDiv').stop(true, true).hide();
                                };
                                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                                    finishClose();
                                } else {
                                    rightProfileCloseTimer = setTimeout(finishClose, 180);
                                }
                            }
                            $(function () {
                                var $menu = $('#rightProfileBtnGroup > .profileMenu');
                                $menu.find('.openThemeOptions, .openThemeOptionsSub').attr('tabindex', '0');
                                // Theme entries stop propagation in the plugin; handle their selection here too.
                                $menu.find('.openThemeOptionsSub').on('click.rightProfile', function () {
                                    toogleRightProfile(true);
                                }).on('mouseover.rightProfile', function () {
                                    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                                        $('#showThemeIframeDiv').stop(true, true);
                                    }
                                });
                            });
                            $(document).on('click.rightProfile', function (event) {
                                var $target = $(event.target);
                                if (!$target.closest('#rightProfileBtnGroup').length || $target.closest('#rightProfileBtnGroup .profileMenu a').length) {
                                    toogleRightProfile(true);
                                }
                            });
                            $(document).on('keydown.rightProfile', function (event) {
                                if (event.key === 'Escape' && $('#rightProfileBtnGroup').hasClass('open')) {
                                    toogleRightProfile(true);
                                    $('#rightProfileButton').focus();
                                }
                            });
                        </script>
                        <?php echo '<!-- navbar line ' . __LINE__ . '-->'; ?>
                        <ul class="dropdown-menu dropdown-menu-right profileMenu">
                            <li class="profileMenuHeader">
                                <img src="<?php echo User::getPhoto(); ?>" class="img img-circle profileMenuAvatar" alt="User Photo"/>
                                <div class="profileMenuIdentity">
                                    <strong class="profileMenuName"><?php echo User::getNameIdentification(); ?></strong>
                                    <small class="profileMenuEmail"><?php echo User::getMail(); ?></small>
                                    <?php if ($signIn = SessionSignIn::current($_SESSION)) { ?>
                                        <small class="profileMenuSignIn">
                                            <span><i class="<?php echo $signIn['icon']; ?>" aria-hidden="true"></i> <?php
                                                echo $signIn['provider'] === null ? __('Signed in with password')
                                                    : str_replace('%s', $signIn['provider'], __('Signed in with %s'));
                                            ?></span>
                                            <?php if ($signIn['email'] !== '') { ?>
                                                <bdi dir="ltr"><?php echo htmlspecialchars($signIn['email'], ENT_QUOTES, 'UTF-8'); ?></bdi>
                                            <?php } ?>
                                        </small>
                                    <?php } ?>
                                </div>
                            </li>
                            <li>
                                <a href="#" onclick="avideoModalIframeFull(webSiteRootURL + 'user');return false;" style="border-radius: 4px 4px 0 0;">
                                    <span class="fa fa-user-circle"></span>
                                    <?php echo __("My Account"); ?>
                                </a>
                            </li>
                            <li hidden data-keyboard-shortcuts-open>
                                <a href="#">
                                    <span class="fas fa-keyboard"></span>
                                    <?php echo __('Keyboard shortcuts'); ?>
                                </a>
                            </li>

                            <?php
                            if (User::canUpload(true)) {
                                ?>
                                <li>
                                    <a href="#" onclick="avideoModalIframeFull(webSiteRootURL + 'mvideos');
                                                        return false;">
                                        <i class="fa-solid fa-film"></i>
                                        <i class="fa-solid fa-headphones"></i>
                                        <?php echo __("My videos"); ?>
                                    </a>
                                </li>
                            <?php }
                            ?>
                            <li>
                                <a href="#" onclick="avideoModalIframeFull('<?php echo User::getChannelLink(); ?>');
                                                return false;" >
                                    <span class="fas fa-play-circle"></span>
                                    <?php echo __($advancedCustomUser->MyChannelLabel); ?>
                                </a>
                            </li>
                            <?php
                            print AVideoPlugin::navBarProfileButtons();
                            if (User::isAdmin()) {
                                ?>
                                <li>
                                    <a href="<?php echo htmlspecialchars($global['webSiteRootURL'] . 'view/siteHealth.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                                        <i class="fas fa-heartbeat" aria-hidden="true"></i>
                                        <?php echo htmlspecialchars(__('Site Health'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                                    </a>
                                </li>
                                <?php
                            }

                            if ((($config->getAuthCanViewChart() == 0) && (User::canUpload())) || (($config->getAuthCanViewChart() == 1) && (User::canViewChart()))) {
                                ?>
                                <li>
                                    <a href="#" onclick="avideoModalIframeFull(webSiteRootURL + 'charts');
                                                        return false;">
                                        <span class="fas fa-tachometer-alt"></span>
                                        <?php echo __("Dashboard"); ?>
                                    </a>
                                </li>
                                <?php
                            }
                            if (User::canUpload()) {
                                ?>
                                <li>
                                    <a href="#" onclick="avideoModalIframeFull(webSiteRootURL + 'subscribes');
                                                        return false;">
                                        <span class="fa fa-check"></span>
                                        <?php echo __("My Subscribers"); ?>
                                    </a>
                                </li>
                                <?php
                                if (Category::canCreateCategory()) {
                                    ?>

                                    <li>
                                        <a href="#" onclick="avideoModalIframeFull(webSiteRootURL + 'categories');
                                                                return false;">
                                            <i class="fa-solid fa-list"></i>
                                            <?php echo __($advancedCustom->CategoryLabel); ?>
                                        </a>

                                    </li>
                                <?php }
                                ?>
                            <?php }
                            ?>
                            <?php if (User::isLogged()) { ?>
                                <li>
                                    <a href="#" onclick="avideoModalIframeFull(webSiteRootURL + 'myComments');return false;">
                                        <i class="fas fa-comments"></i>
                                        <?php echo __("My Comments"); ?>
                                    </a>
                                </li>
                            <?php } ?>
                            <?php
                            if (!$advancedCustomUser->disableSignOutButton) {
                                ?>
                                <li class="profileSignOut">
                                    <a href="#" onclick="avideoLogoff(true);" >
                                        <?php
                                        $userCookie = User::getUserCookieCredentials();
                                        if ((!empty($userCookie))) {
                                            ?>
                                            <i class="fas fa-lock text-muted" style="opacity: 0.2;"></i>
                                            <?php
                                        } else {
                                            ?>
                                            <i class="fas fa-lock-open text-muted" style="opacity: 0.2;"></i>
                                        <?php }
                                        ?>
                                        <i class="fas fa-sign-out-alt"></i> <?php echo __("Sign out"); ?>
                                    </a>
                                </li>
                            <?php }
                            ?>

                        </ul>
                        <?php
                    } else if (empty($advancedCustomUser->signInOnRight)) {
                        ?>
                        <a class="btn btn-default navbar-btn line_<?php echo __LINE__; ?>" href="<?php echo $global['webSiteRootURL']; ?>user"
                           id="rightLoginButton" style="min-height:34px; padding: 6px 12px; border-width: 1px;"
                           data-html="true" title="<?php echo __("Login"); ?>" data-placement="left">
                            <i class="fas fa-sign-in-alt"></i>
                        </a>
                    <?php }
                    ?>
                </div>

            </li>
        </ul>
    </div>
<?php }
?>
