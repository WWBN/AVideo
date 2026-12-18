<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

$global['openGraphPageURL'] = $global['webSiteRootURL'] . 'policies';
$metaDescription = 'Policies';
$page = new Page('Policies', 'policies');
$page->setExtraStyles(['view/css/policies.css']);
$page->setExtraScripts(['view/js/policies.js']);
$policyData = AVideoPlugin::getDataObjectIfEnabled('Customize');
$policyContent = '';
// Saved text is published only while Customize is enabled; while it is installed but off,
// getDataObjectIfEnabled() still loads the class and the default template is shown.
if (is_object($policyData) && isset($policyData->policyPage) && is_object($policyData->policyPage)) {
    $policyContent = $policyData->policyPage->value ?? '';
}
if (class_exists('Customize') && method_exists('Customize', 'getPolicyPageContent')) {
    $policyContent = Customize::getPolicyPageContent($policyContent);
}
$hasPolicies = is_string($policyContent) && trim($policyContent) !== '';
$siteTitle = is_object($config) && method_exists($config, 'getWebSiteTitle') ? (string) $config->getWebSiteTitle() : '';
?>
<div class="container policiesPage">
    <header class="policiesHero">
        <?php if ($siteTitle !== '') { ?>
            <span class="policiesEyebrow"><i class="fas fa-shield-alt" aria-hidden="true"></i> <?php echo htmlspecialchars($siteTitle, ENT_QUOTES, 'UTF-8'); ?></span>
        <?php } ?>
        <h1><?php echo __('Policies'); ?></h1>
        <p class="policiesLead"><?php echo __('Please read these policies carefully. They explain the rules for using this site and how your information is handled.'); ?></p>
    </header>
    <div class="policiesLayout">
        <nav class="policiesToc" aria-labelledby="policiesTocTitle" hidden>
            <details>
                <summary id="policiesTocTitle"><i class="fas fa-list-ul" aria-hidden="true"></i> <?php echo __('On this page'); ?></summary>
                <ol></ol>
            </details>
        </nav>
        <article class="panel panel-default policiesArticle">
            <div class="panel-body">
                <div class="policiesBody">
                    <?php
                    if ($hasPolicies) {
                        echo $policyContent;
                    } else {
                        echo '<p class="policiesEmpty"><i class="far fa-file-alt" aria-hidden="true"></i> ' . __('No policies have been published yet.') . '</p>';
                    }
                    ?>
                </div>
                <div class="policiesFooter">
                    <i class="fas fa-envelope" aria-hidden="true"></i>
                    <span><?php echo __('Questions about these policies?'); ?></span>
                    <a href="<?php echo htmlspecialchars($global['webSiteRootURL'] . 'contact', ENT_QUOTES, 'UTF-8'); ?>"><?php echo __('Contact us'); ?></a>
                </div>
            </div>
        </article>
    </div>
</div>
<?php
$page->print();
