<?php
/**
 * Age gate card, shared by the gate page (view/ageVerification/gatePage.php), the site-wide overlay and
 * the For Kids mode switch. Built by AgeVerification::getCardHTML(), which sets $ageGate and $_ageGateMonths.
 * The card has both states (ask and refused); view/js/ageVerification.js switches between them.
 */
$_ageGateId = preg_replace('/[^a-z0-9_-]/i', '', $ageGate['id']);
$_ageGateEsc = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$_ageGateYear = intval(date('Y'));
$_ageGateRefused = $ageGate['status'] === AgeVerification::STATUS_DENIED;
// Kids switch and the gate opened from a blurred thumbnail: the secondary button closes the card instead of leaving
$_ageGateCancelable = $ageGate['context'] === AgeVerification::CONTEXT_KIDS || !empty($ageGate['dismissible']);
?>
<div class="avideoAgeGate-card <?php echo $_ageGateRefused ? 'avideoAgeGate-is-denied' : ''; ?>"
     id="<?php echo $_ageGateId; ?>"
     role="dialog" aria-modal="true" aria-labelledby="<?php echo $_ageGateId; ?>Title" aria-describedby="<?php echo $_ageGateId; ?>Message"
     data-context="<?php echo $_ageGateEsc($ageGate['context']); ?>"
     data-method="<?php echo $_ageGateEsc($ageGate['method']); ?>"
     data-minimum-age="<?php echo intval($ageGate['minimumAge']); ?>"
     data-client-only="<?php echo empty($ageGate['clientOnly']) ? '0' : '1'; ?>"
     data-endpoint="<?php echo $_ageGateEsc($ageGate['endpoint']); ?>"
     data-token="<?php echo $_ageGateEsc($ageGate['token'] ?? ''); ?>"
     data-msg-invalid="<?php echo $_ageGateEsc(__('Please enter a valid date of birth.')); ?>"
     data-msg-error="<?php echo $_ageGateEsc(__('Something went wrong. Please try again.')); ?>">

    <div class="avideoAgeGate-state avideoAgeGate-state-ask">
        <div class="avideoAgeGate-badge" aria-hidden="true"><?php echo intval($ageGate['minimumAge']); ?>+</div>
        <h1 class="avideoAgeGate-title" id="<?php echo $_ageGateId; ?>Title"><?php echo $_ageGateEsc($ageGate['headline']); ?></h1>
        <?php if (!empty($ageGate['subtitle'])) { ?>
            <p class="avideoAgeGate-subtitle"><?php echo $_ageGateEsc($ageGate['subtitle']); ?></p>
        <?php } ?>
        <p class="avideoAgeGate-message" id="<?php echo $_ageGateId; ?>Message"><?php echo nl2br($_ageGateEsc($ageGate['message'])); ?></p>

        <?php if (!empty($ageGate['needsLogin'])) { ?>
            <div class="avideoAgeGate-actions">
                <a href="<?php echo $_ageGateEsc($ageGate['loginURL']); ?>" class="avideoAgeGate-btn avideoAgeGate-btn-primary">
                    <i class="fas fa-sign-in-alt" aria-hidden="true"></i> <?php echo __('Sign in to confirm your age'); ?>
                </a>
                <?php if (!empty($ageGate['dismissible'])) { ?>
                    <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-secondary" data-age-gate-cancel>
                        <?php echo __('Cancel'); ?>
                    </button>
                <?php } else { ?>
                    <a href="<?php echo $_ageGateEsc($ageGate['exitURL']); ?>" class="avideoAgeGate-btn avideoAgeGate-btn-secondary">
                        <?php echo __('Go back'); ?>
                    </a>
                <?php } ?>
            </div>
            <p class="avideoAgeGate-hint">
                <?php echo __("Don't have an account?"); ?>
                <a href="<?php echo $_ageGateEsc($ageGate['signUpURL']); ?>"><?php echo __('Sign up'); ?></a>
            </p>
        <?php } elseif (!empty($ageGate['didit'])) { ?>
            <?php if (!empty($ageGate['diditSandbox'])) { ?>
                <p class="avideoAgeGate-hint"><?php echo __('Test environment — no real age verification is performed.'); ?></p>
            <?php } ?>
            <ol class="avideoAgeGate-steps">
                <li><?php echo __('Have a government-issued photo ID ready.'); ?></li>
                <li><?php echo __('Continue to the secure ID check and follow the steps.'); ?></li>
                <li><?php echo __('Return here and check the result to unlock this account.'); ?></li>
            </ol>
            <div class="avideoAgeGate-error" role="alert" aria-live="assertive" hidden></div>
            <p class="avideoAgeGate-progress" role="status" aria-live="polite"></p>
            <div class="avideoAgeGate-actions">
                <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-primary" data-age-gate-didit="start">
                    <i class="fas fa-shield-alt" aria-hidden="true"></i> <?php echo __('Verify my age'); ?>
                </button>
                <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-secondary" data-age-gate-didit="status">
                    <?php echo __('I have finished — check my result'); ?>
                </button>
                <?php if ($_ageGateCancelable) { ?>
                    <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-secondary" data-age-gate-cancel><?php echo __('Cancel'); ?></button>
                <?php } else { ?>
                    <a href="<?php echo $_ageGateEsc($ageGate['exitURL']); ?>" class="avideoAgeGate-btn avideoAgeGate-btn-secondary"><?php echo __('Leave'); ?></a>
                <?php } ?>
            </div>
        <?php } elseif (!empty($ageGate['askBirthDate'])) { ?>
            <form class="avideoAgeGate-form" novalidate>
                <fieldset>
                    <legend class="avideoAgeGate-label"><?php echo __('Enter your date of birth'); ?></legend>
                    <div class="avideoAgeGate-dob">
                        <?php foreach ($ageGate['dateOrder'] as $_ageGateField) { ?>
                            <?php if ($_ageGateField === 'day') { ?>
                                <label class="sr-only" for="<?php echo $_ageGateId; ?>Day"><?php echo __('Day'); ?></label>
                                <select class="form-control avideoAgeGate-select" id="<?php echo $_ageGateId; ?>Day" name="birth_date_day" autocomplete="bday-day" required>
                                    <option value=""><?php echo __('Day'); ?></option>
                                    <?php for ($_ageGateDay = 1; $_ageGateDay <= 31; $_ageGateDay++) { ?>
                                        <option value="<?php echo $_ageGateDay; ?>"><?php echo $_ageGateDay; ?></option>
                                    <?php } ?>
                                </select>
                            <?php } elseif ($_ageGateField === 'month') { ?>
                                <label class="sr-only" for="<?php echo $_ageGateId; ?>Month"><?php echo __('Month'); ?></label>
                                <select class="form-control avideoAgeGate-select" id="<?php echo $_ageGateId; ?>Month" name="birth_date_month" autocomplete="bday-month" required>
                                    <option value=""><?php echo __('Month'); ?></option>
                                    <?php foreach ($_ageGateMonths as $_ageGateMonth => $_ageGateMonthName) { ?>
                                        <option value="<?php echo intval($_ageGateMonth); ?>"><?php echo $_ageGateEsc($_ageGateMonthName); ?></option>
                                    <?php } ?>
                                </select>
                            <?php } else { ?>
                                <label class="sr-only" for="<?php echo $_ageGateId; ?>Year"><?php echo __('Year'); ?></label>
                                <select class="form-control avideoAgeGate-select" id="<?php echo $_ageGateId; ?>Year" name="birth_date_year" autocomplete="bday-year" required>
                                    <option value=""><?php echo $_ageGateEsc(mb_strtoupper(mb_substr(__('Year'), 0, 1)) . mb_substr(__('Year'), 1)); ?></option>
                                    <?php for ($_ageGateY = $_ageGateYear; $_ageGateY >= $_ageGateYear - AgeVerification::MAXIMUM_AGE_IN_YEARS; $_ageGateY--) { ?>
                                        <option value="<?php echo $_ageGateY; ?>"><?php echo $_ageGateY; ?></option>
                                    <?php } ?>
                                </select>
                            <?php } ?>
                        <?php } ?>
                    </div>
                </fieldset>
                <div class="avideoAgeGate-error" role="alert" aria-live="assertive" hidden></div>
                <div class="avideoAgeGate-actions">
                    <button type="submit" class="avideoAgeGate-btn avideoAgeGate-btn-primary">
                        <?php echo __('Continue'); ?>
                    </button>
                    <?php if ($_ageGateCancelable) { ?>
                        <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-secondary" data-age-gate-cancel>
                            <?php echo __('Cancel'); ?>
                        </button>
                    <?php } else { ?>
                        <a href="<?php echo $_ageGateEsc($ageGate['exitURL']); ?>" class="avideoAgeGate-btn avideoAgeGate-btn-secondary">
                            <?php echo __('Leave'); ?>
                        </a>
                    <?php } ?>
                </div>
            </form>
        <?php } else { ?>
            <div class="avideoAgeGate-error" role="alert" aria-live="assertive" hidden></div>
            <div class="avideoAgeGate-actions">
                <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-primary" data-age-gate-confirm>
                    <?php echo sprintf(__('I am %d or older - Enter'), intval($ageGate['minimumAge'])); ?>
                </button>
                <?php if (!empty($ageGate['dismissible'])) { ?>
                    <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-secondary" data-age-gate-cancel>
                        <?php echo __('Cancel'); ?>
                    </button>
                <?php } else { ?>
                    <a href="<?php echo $_ageGateEsc($ageGate['exitURL']); ?>" class="avideoAgeGate-btn avideoAgeGate-btn-secondary">
                        <?php echo sprintf(__('I am under %d - Leave'), intval($ageGate['minimumAge'])); ?>
                    </a>
                <?php } ?>
            </div>
        <?php } ?>

        <p class="avideoAgeGate-legal">
            <i class="fas fa-shield-alt" aria-hidden="true"></i>
            <?php
            if (!empty($ageGate['didit'])) {
                echo __('A verification partner checks your ID. This site saves only the result, never your document or selfie. Access remains locked while the check is incomplete or in review.');
            } elseif (!empty($ageGate['clientOnly'])) {
                echo __('Your date of birth is used only on this device to check your age.');
            } elseif (!empty($ageGate['isLogged']) && !empty($ageGate['askBirthDate'])) {
                echo __('Your date of birth is saved in your profile so we do not ask again.');
            } elseif (!empty($ageGate['askBirthDate'])) {
                echo __('Your date of birth is used only to check your age and is not stored. We remember the result on this device.');
            } else {
                echo __('We remember your answer on this device.');
            }
            ?>
        </p>
    </div>

    <div class="avideoAgeGate-state avideoAgeGate-state-denied">
        <div class="avideoAgeGate-badge avideoAgeGate-badge-denied" aria-hidden="true"><i class="fas fa-ban"></i></div>
        <h1 class="avideoAgeGate-title"><?php echo $ageGate['context'] === AgeVerification::CONTEXT_KIDS ? __('For Kids mode stays on') : __('This content is not available to you'); ?></h1>
        <p class="avideoAgeGate-message">
            <?php
            if ($ageGate['context'] === AgeVerification::CONTEXT_KIDS) {
                echo sprintf(__('You must be at least %d years old to turn off For Kids mode.'), intval($ageGate['minimumAge']));
            } else {
                echo sprintf(__('Based on the information provided, you cannot view content restricted to viewers %d or older.'), intval($ageGate['minimumAge']));
            }
            ?>
        </p>
        <?php if (!empty($ageGate['didit'])) { ?>
            <p class="avideoAgeGate-hint avideoAgeGate-denied-notice" role="status" aria-live="polite"><?php echo $_ageGateEsc($ageGate['deniedNotice'] ?? ''); ?></p>
        <?php } ?>
        <div class="avideoAgeGate-actions">
            <?php if ($_ageGateCancelable) { ?>
                <button type="button" class="avideoAgeGate-btn avideoAgeGate-btn-primary" data-age-gate-cancel>
                    <?php echo __('Close'); ?>
                </button>
            <?php } else { ?>
                <a href="<?php echo $_ageGateEsc($ageGate['exitURL']); ?>" class="avideoAgeGate-btn avideoAgeGate-btn-primary">
                    <?php echo __('Go back'); ?>
                </a>
            <?php } ?>
        </div>
    </div>
</div>
