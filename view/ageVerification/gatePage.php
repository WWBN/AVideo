<?php
/**
 * Page shown instead of an age-restricted video, live or category until the viewer is verified.
 * Included by AgeVerification::showGatePage(), which sets $ageGateCardHTML and $ageGateImage.
 * It never prints a playable source: the artwork, when there is one, is only a blurred background.
 */
global $global;
$global['doNotLoadPlayer'] = 1;
setIsConfirmationPage();
header('X-Robots-Tag: noindex', true);
header('Cache-Control: private, no-store', true);

$_page = new Page(['Age verification']);
$_page->setExtraStyles(['view/css/ageVerification.css']);
$_page->setExtraScripts(['view/js/ageVerification.js']);
$_ageGateBackdrop = '';
if (!empty($ageGateImage) && isValidURL($ageGateImage)) {
    $_ageGateBackdrop = 'url(' . json_encode((string) $ageGateImage, JSON_UNESCAPED_SLASHES) . ')';
}
?>
<section class="avideoAgeGate-page" <?php if ($_ageGateBackdrop !== '') { ?>style="--avideo-age-gate-image: <?php echo htmlspecialchars($_ageGateBackdrop, ENT_QUOTES, 'UTF-8'); ?>;"<?php } ?>>
    <div class="avideoAgeGate-backdrop" aria-hidden="true"></div>
    <div class="avideoAgeGate-shade" aria-hidden="true"></div>
    <div class="avideoAgeGate-center">
        <?php echo $ageGateCardHTML; ?>
    </div>
</section>
<?php
$_page->print();
