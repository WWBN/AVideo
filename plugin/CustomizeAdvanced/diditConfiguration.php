<?php
require_once __DIR__ . '/../../videos/configuration.php';
if (!User::isAdmin()) {
    forbiddenPage(__('Permission denied'), true);
}
require_once $global['systemRootPath'] . 'admin/functions.php';
require_once __DIR__ . '/AgeVerificationDidit.php';
header('Cache-Control: no-store');
$_page = new Page([__('Didit age verification setup')]);
$_page->setExtraScripts(['view/js/adminSettings.js', 'plugin/CustomizeAdvanced/diditSetup.js', 'plugin/CustomizeAdvanced/diditAdmin.js']);
$_page->setExtraStyles(['view/css/integration-settings.css']);
$diditConfig = AgeVerificationDidit::getConfig();
$diditWebhook = $global['webSiteRootURL'] . 'plugin/CustomizeAdvanced/diditWebhook.php';
// Keep one standard settings form: collapsed/inactive inputs must still be submitted on Save.
$diditObject = AVideoPlugin::getObjectData('CustomizeAdvanced');
list($diditHelp, $diditInfo) = getAdminPluginFieldTexts('CustomizeAdvanced');
$diditLabels = [
    'ageVerificationDiditAPIKey' => ['API key', ' '],
    'ageVerificationDiditLiveAPIKey' => ['API key', ' '],
    'ageVerificationDiditEnabled' => ['Enable Didit', 'Require a document age check for signed-in viewers.'],
    'ageVerificationDiditSandbox' => ['Test mode (Sandbox)', 'Use test credentials and test results.'],
    'ageVerificationDiditWorkflow' => ['Workflow ID', 'Required: a workflow with mandatory ID verification.'],
    'ageVerificationDiditLiveWorkflow' => ['Workflow ID', 'Required: a workflow with mandatory ID verification.'],
    'ageVerificationDiditWebhookSecret' => ['Webhook signing secret', 'Optional when checking results from the return page.'],
    'ageVerificationDiditLiveWebhookSecret' => ['Webhook signing secret', 'Optional when checking results from the return page.'],
    'ageVerificationDiditLiveWebhookURL' => ['Live webhook URL', 'Leave blank to receive Live events on this site.'],
    'ageVerificationMode' => ['Where to ask', 'Choose Whole site or restricted categories to require verification.'],
    'ageVerificationMinimumAge' => ['Minimum age', ' '],
    'ageVerificationExitURL' => ['Leave button URL', 'Leave blank to use the default destination.'],
];
$diditFilter = [];
foreach ($diditLabels as $field => [$label, $description]) {
    $diditHelp[$field]['name'] = __($label);
    $diditFilter[$field] = $description === ' ' ? ' ' : __($description);
}
$diditForm = is_object($diditObject) ? jsonToFormElements($diditObject, $diditFilter, $diditHelp, []) : [];
if (isAdvancedConfigurationsDisabled()) {
    foreach (getDangerousConfigKeys('CustomizeAdvanced') as $field) {
        unset($diditForm[$field]);
    }
}
$diditRender = function (array $fields, $environment = '') use ($diditForm) {
    $attributes = $environment ? ' data-environment="' . $environment . '"' : '';
    // The shared renderer supplies fields, while this page owns their grid layout.
    echo '<table class="integration-fields' . ($environment ? ' didit-environment-fields' : '') . '"' . $attributes . '><tbody>';
    foreach ($fields as $field) {
        // Mask ciphertext even before JavaScript initializes. Plaintext is fetched only on Reveal.
        echo str_replace("type='encrypted'", "type='password' autocomplete='off' data-didit-secret='1'", $diditForm[$field] ?? '');
    }
    echo '</tbody></table>';
};
?>
<script>
var adminSaveToken = <?php echo json_encode(getToken(3600)); ?>;
var adminSettingsMessages = <?php echo json_encode(['saved' => __('Saved'), 'saving' => __('Saving...'), 'error' => __('Unable to save. Please try again.')]); ?>;
</script>
<div class="container-fluid didit-setup integration-workspace">
    <div class="integration-ambient bg-primary" aria-hidden="true"></div>
    <header class="integration-header">
        <div class="integration-brand">
            <div class="integration-brand-icon bg-primary"><i class="fas fa-fingerprint" aria-hidden="true"></i></div>
            <div>
                <p class="integration-eyebrow text-muted"><?php echo __('Identity & access'); ?></p>
                <h1>Didit <span><?php echo __('age verification'); ?></span></h1>
                <p class="text-muted"><?php echo __('A secure age check. A seamless viewing experience.'); ?></p>
            </div>
        </div>
        <div class="integration-header-actions">
            <?php echo getTourHelpButton('plugin/CustomizeAdvanced/didit.help.json', 'btn btn-default'); ?>
        </div>
    </header>
    <div class="integration-layout">
        <div class="integration-main">
            <div id="didit-settings" class="panel panel-default integration-panel">
                <div class="integration-panel-heading">
                    <span class="integration-section-icon text-primary"><i class="fas fa-plug" aria-hidden="true"></i></span>
                    <div><h2><?php echo __('Connect your account'); ?></h2><p class="text-muted"><?php echo __('Add your API key and choose your preferences.'); ?></p></div>
                </div>
                <form class="adminOptionsForm">
                    <input type="hidden" name="pluginName" value="CustomizeAdvanced">
                    <input type="hidden" name="pluginsList" value="<?php echo xss_esc(implode('|', array_keys($diditForm))); ?>">
                    <?php echo AVideoPlugin::getDependencyWarningHTML('CustomizeAdvanced'); ?>
                    <div class="integration-form-body">
                    <div id="didit-connection">
                        <div class="integration-credential">
                        <p id="didit-environment" class="integration-environment text-primary"><i class="fas fa-circle" aria-hidden="true"></i> <span data-didit-environment-label><?php echo $diditConfig['sandbox'] ? __('Sandbox credentials — testing only') : __('Live credentials'); ?></span></p>
                        <?php
                        $diditRender(['ageVerificationDiditAPIKey'], 'sandbox');
                        $diditRender(['ageVerificationDiditLiveAPIKey'], 'live');
                        ?>
                        </div>
                        <div class="integration-switches">
                        <?php
                        $diditRender(['ageVerificationDiditEnabled', 'ageVerificationDiditSandbox']);
                        ?>
                        </div>
                    </div>
                    <details class="didit-disclosure integration-disclosure" id="didit-advanced" <?php echo empty($diditConfig['workflow']) ? 'open' : ''; ?>>
                        <summary><span class="integration-section-icon text-primary"><i class="fas fa-sliders-h" aria-hidden="true"></i></span><span><?php echo __('Connection and optional settings'); ?></span><i class="fas fa-chevron-down integration-chevron" aria-hidden="true"></i></summary>
                        <div class="didit-disclosure-body integration-disclosure-body">
                            <div class="form-group">
                                <label for="didit-credential-environment"><?php echo __('Edit credentials for'); ?></label>
                                <select id="didit-credential-environment" class="form-control">
                                    <option value="sandbox" <?php echo $diditConfig['sandbox'] ? 'selected' : ''; ?>>Sandbox</option>
                                    <option value="live" <?php echo !$diditConfig['sandbox'] ? 'selected' : ''; ?>>Live</option>
                                </select>
                                <p class="help-block"><?php echo __('Editing Live credentials does not turn off test mode.'); ?></p>
                            </div>
                            <?php
                            $diditRender(['ageVerificationDiditWorkflow', 'ageVerificationDiditWebhookSecret'], 'sandbox');
                            $diditRender(['ageVerificationDiditLiveWorkflow', 'ageVerificationDiditLiveWebhookSecret', 'ageVerificationDiditLiveWebhookURL'], 'live');
                            $diditRender(['ageVerificationMode', 'ageVerificationMinimumAge', 'ageVerificationExitURL']);
                            ?>
                            <section id="didit-webhook-setup">
                <h2 class="h4"><?php echo __('Connect webhooks'); ?></h2>
                <p class="help-block"><?php echo __('Optional. Save first, then connect using a key with Webhooks Read/Write.'); ?></p>
                <div class="didit-environment-fields" data-environment="sandbox">
                <p><code><?php echo xss_esc($diditWebhook); ?></code></p>
                <button type="button" class="btn btn-default didit-webhook-button" data-environment="sandbox"><?php echo __('Connect Sandbox webhook'); ?></button>
                </div>
                <div class="didit-environment-fields" data-environment="live">
                <p><code><?php
                    $liveConfig = AgeVerificationDidit::getConfig(false);
                    echo xss_esc($liveConfig['webhookURL'] ?: $diditWebhook);
                ?></code></p>
                <?php if (!empty($liveConfig['webhookURL']) && $liveConfig['webhookURL'] !== $diditWebhook) { ?>
                    <div class="alert alert-info"><?php echo __('Live events will be received by another site. A newly created destination stays disabled until the matching plugin and Live credentials are installed there. Enable it in Didit after deployment, then confirm a test delivery.'); ?></div>
                <?php } ?>
                <button type="button" class="btn btn-default didit-webhook-button" data-environment="live"><?php echo __('Connect Live webhook'); ?></button>
                </div>
                <div id="didit-webhook-result" role="status" aria-live="polite"><?php
                    echo xss_esc($_SESSION['diditWebhookNotice'] ?? '');
                    unset($_SESSION['diditWebhookNotice']);
                ?></div>
                            </section>
                        </div>
                    </details>
                    </div>
                    <div class="integration-footer">
                        <span class="integration-security-note text-muted"><i class="fas fa-lock" aria-hidden="true"></i> <?php echo __('Credentials stored encrypted'); ?></span>
                        <p class="didit-save"><button type="submit" class="btn btn-primary"><i class="fas fa-save" aria-hidden="true"></i> <?php echo __('Save settings'); ?></button></p>
                    </div>
                    <div class="integration-feedback">
                        <div class="admin-save-status" role="status" aria-live="polite"></div>
                        <div id="didit-secret-status" role="status" aria-live="polite"></div>
                    </div>
                </form>
            </div>
            <details id="didit-account-admin" class="didit-disclosure integration-disclosure integration-tool panel panel-default">
                <summary><span class="integration-section-icon text-primary"><i class="fas fa-user-shield" aria-hidden="true"></i></span><span><?php echo __('Manage an account age check'); ?></span><i class="fas fa-chevron-down integration-chevron" aria-hidden="true"></i></summary>
                <div class="didit-disclosure-body integration-disclosure-body">
                    <p class="help-block"><?php echo __('Manual decisions apply to the current environment and policy. They are recorded as administrator overrides.'); ?></p>
                    <div class="form-group">
                        <label for="didit-admin-user"><?php echo __('Find an account'); ?></label>
                        <input id="didit-admin-user" class="form-control" autocomplete="off" placeholder="<?php echo xss_esc(__('Search by name or username')); ?>">
                        <input id="didit-admin-user-id" type="hidden">
                    </div>
                    <div id="didit-admin-account-state" class="alert alert-info" role="status" aria-live="polite"><?php echo __('Select an account to see its current status.'); ?></div>
                    <form id="didit-admin-action-form">
                        <div class="form-group">
                            <label for="didit-admin-action"><?php echo __('Action'); ?></label>
                            <select id="didit-admin-action" class="form-control">
                                <option value="require_new"><?php echo __('Require a new Didit check'); ?></option>
                                <option value="approve"><?php echo __('Approve manually'); ?></option>
                                <option value="block"><?php echo __('Block manually'); ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="didit-admin-reason"><?php echo __('Reason'); ?></label>
                            <textarea id="didit-admin-reason" class="form-control" rows="2" maxlength="500" required></textarea>
                            <p class="help-block"><?php echo __('Use a short operational reason. Do not include document details or birth dates. The administrator, action, reason and time are recorded.'); ?></p>
                        </div>
                        <button type="submit" class="btn btn-primary" id="didit-admin-apply" disabled><?php echo __('Apply to this account'); ?></button>
                    </form>
                    <div id="didit-admin-result" role="status" aria-live="polite"></div>
                    <h3 class="h5"><?php echo __('Recent administrator changes'); ?></h3>
                    <ul id="didit-admin-history" class="list-group"></ul>
                </div>
            </details>
            <details class="didit-disclosure integration-disclosure integration-tool panel panel-default" id="didit-setup-help">
                <summary><span class="integration-section-icon text-primary"><i class="fas fa-book-open" aria-hidden="true"></i></span><span><?php echo __('Setup help'); ?></span><i class="fas fa-chevron-down integration-chevron" aria-hidden="true"></i></summary>
                <div class="didit-disclosure-body integration-disclosure-body">
                    <ol id="didit-checklist">
                        <li><?php echo __('Use a Didit workflow with mandatory ID verification and your minimum age. Copy its ID into Connection and optional settings.'); ?></li>
                        <li><?php echo __('Paste the API key with session creation, decision-read and deletion permissions. Save and test with a regular account in Sandbox.'); ?></li>
                    </ol>
                    <p><?php echo __('The configured workflow is preserved. A workflow ID is required for first-time setup. Sandbox and Live credentials stay separate.'); ?></p>
                    <p><?php echo __('An administrator or a change to the verification policy can require a new check.'); ?></p>
                    <p id="didit-privacy"><?php echo __('Only a minimal account receipt is saved. Provider sessions are deleted after final decisions. Configure abandoned-session retention in Didit and review privacy and legal requirements before launch.'); ?></p>
                </div>
            </details>
        </div>
        <aside class="panel panel-default integration-panel integration-assurance">
            <div class="integration-assurance-art" aria-hidden="true">
                <span class="integration-assurance-ring"></span>
                <span class="integration-assurance-shield bg-primary"><i class="fas fa-shield-alt"></i></span>
                <span class="integration-assurance-check bg-success text-success"><i class="fas fa-check"></i></span>
            </div>
            <p class="integration-eyebrow text-muted"><?php echo __('Built to remember'); ?></p>
            <h2><?php echo __('One check.'); ?><br><?php echo __('Lasting access.'); ?></h2>
            <p class="text-muted"><?php echo __('Approvals stay saved on the user account. No periodic paid recheck.'); ?></p>
            <ul class="integration-benefits">
                <li><i class="fas fa-user-check text-primary" aria-hidden="true"></i> <?php echo __('Saved to the account'); ?></li>
                <li><i class="fas fa-laptop text-primary" aria-hidden="true"></i> <?php echo __('Works across devices'); ?></li>
                <li><i class="fas fa-id-card text-primary" aria-hidden="true"></i> <?php echo __('Document-based verification'); ?></li>
            </ul>
            <p class="integration-policy-note text-muted"><?php echo __('An administrator or a change to the verification policy can require a new check.'); ?></p>
            <p class="integration-policy-note text-muted"><?php echo sprintf(__('To limit paid sessions, a viewer waits %d seconds between checks and can start at most %d checks in 24 hours. An unreadable or invalid ID can be tried again; an underage result waits %d days, so the viewer can check again after a birthday. Viewers never see the Didit name.'), AgeVerificationDidit::RESTART_COOLDOWN, AgeVerificationDidit::MAX_ATTEMPTS, max(1, intval($diditConfig['rememberDays']))); ?></p>
            <a class="integration-guide-link" href="https://github.com/WWBN/AVideo/wiki/Age-Verification" target="_blank" rel="noopener noreferrer"><?php echo __('Step-by-step setup guide'); ?> <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
        </aside>
    </div>
</div>
<?php $_page->print(); ?>
