<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
$email = '';
$name = '';
if (User::isLogged()) {
    $name = User::getNameIdentification();
    $email = User::getEmail_();
}
$metaDescription = " Contact Form";

$_page = new Page(array('Contact Us'));
?>
<div class="container-fluid">
    <div class="panel panel-default content-reading">
        <div class="panel-heading content-page-header">
            <h1 class="content-heading"><i class="fas fa-envelope-open-text text-primary" aria-hidden="true"></i> <?php echo __('Contact Us Today!'); ?></h1>
        </div>
        <div class="panel-body">
            <form method="post" id="contact_form">
                <input type="hidden" name="contactForm" value="1">
                <div class="row">
                    <div class="form-group col-sm-6">
                        <label for="contactName"><?php echo __("Name"); ?></label>
                        <input name="first_name" id="contactName" autocomplete="name" class="form-control" value="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="form-group col-sm-6">
                        <label for="formEmail"><?php echo __("E-mail"); ?></label>
                        <input name="email" id="formEmail" autocomplete="email" class="form-control" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" type="email" required>
                    </div>
                </div>
                <div class="form-group <?php echo empty($advancedCustom->doNotShowWebsiteOnContactForm) ? "" : "hidden" ?>">
                    <label for="contactWebsite"><?php echo __("Website"); ?></label>
                    <input name="website" id="contactWebsite" autocomplete="url" class="form-control">
                </div>
                <div class="form-group">
                    <label for="contactMessage"><?php echo __("Message"); ?></label>
                    <textarea class="form-control" name="comment" id="contactMessage" rows="6" required></textarea>
                </div>
                <div class="form-group">
                    <label for="contactCaptchaText"><?php echo __("Type the code"); ?></label>
                    <?php
                    $capcha = getCaptcha('contactCaptcha');
                    echo $capcha['content'];
                    ?>
                </div>
                <div class="content-toolbar content-form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane" aria-hidden="true"></i> <?php echo __("Send"); ?>
                    </button>
                </div>
            </form>
            <div class="alert alert-success hidden" role="status" id="messageSuccess">
                <i class="fas fa-check-circle" aria-hidden="true"></i> <?php echo __("Your message has been sent!"); ?>
            </div>
        </div>
    </div>
</div>
<script>
    $(document).ready(function() {

        $('#contact_form').submit(function(evt) {
            evt.preventDefault();
            if (!this.checkValidity()) {
                return false;
            }
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'sendEmail',
                data: $('#contact_form').serializeArray(),
                type: 'post',
                success: function(response) {
                    if (!response.error) {
                        avideoAlertSuccess(__("Your message has been sent!"));

                        $("#contact_form").hide();
                        $("#messageSuccess").removeClass("hidden");
                    } else {
                        avideoAlertError(response.error);
                    }
                },
                error: function() { avideoToastError(__('Request failed. Please check your connection.')); },
                complete: function() {
                    modal.hidePleaseWait();
                    <?php echo $capcha['btnReloadCapcha']; ?>
                }
            });
            return false;
        });

    });
</script>
<?php
$_page->print();
?>