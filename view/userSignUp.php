<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

if (User::isLogged()) {
    header("Location: {$global['webSiteRootURL']}user");
    exit;
}

$_page = new Page(array('Sign Up'));
$_page->setIncludeBGAnimation(true);
?>

<div class="container-fluid">
    <?php
    include $global['systemRootPath'] . 'view/userSignUpBody.php';
    ?>
</div><!--/.container-->

<?php
$_page->print();
?>