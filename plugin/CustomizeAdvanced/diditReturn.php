<?php
require_once __DIR__ . '/../../videos/configuration.php';
// The return query is never evidence of approval. The signed-in viewer checks the stored session by POST.
if (!User::isLogged()) {
    forbiddenPage(__('Sign in to check your age verification.'));
}
if (!AgeVerification::isEnabled() || AgeVerification::isVerified()) {
    $returnTo = $_SESSION['diditAgeReturnTo'] ?? '';
    unset($_SESSION['diditAgeReturnTo']);
    header('Location: ' . (is_string($returnTo) && !preg_match('/[\r\n\\\\]/', $returnTo) && isSafeRedirectURL($returnTo) ? $returnTo : getHomePageURL()));
    exit;
}
$_page = new Page([__('Age verification')]);
// The browser can return before the webhook finishes. Check once automatically; keep the manual retry available.
$_page->setInlineScripts('$(function () { $(".avideoAgeGate-card[data-method=didit]").first().find("[data-age-gate-didit=status]").trigger("click"); });');
?>
<?php echo AgeVerification::getAssetsHTML(); ?>
<?php // Same container as gatePage.php: it defines the card's color variables (a bare card renders unstyled). ?>
<section class="avideoAgeGate-page">
    <div class="avideoAgeGate-shade" aria-hidden="true"></div>
    <div class="avideoAgeGate-center">
        <?php echo AgeVerification::getCardHTML(AgeVerification::CONTEXT_SITE, ['title' => __('Welcome back. We still need to confirm the result of your ID check securely before unlocking content.')]); ?>
    </div>
</section>
<?php $_page->print(); ?>
