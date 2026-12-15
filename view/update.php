<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
_session_start();
unset($_SESSION['sessionCache']['thereIsAnyRemoteUpdate']);
unset($_SESSION['sessionCache']['thereIsAnyUpdate']);
_session_write_close();
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isAdmin()) {
    forbiddenPage("");
    exit;
}
adminSecurityCheck(true);
require_once $global['systemRootPath'] . 'objects/functionsUpdate.php';
$updateFiles = getUpdatesFilesArray();
$updateError = '';
if (!empty($_POST['updateFile'])) {
    $updateState = getAVideoUpdateFileState($global['systemRootPath'], $_POST['updateFile'], $updateFiles, $config->getVersion());
    if ($updateState === 'invalid') {
        forbiddenPage('Invalid update file', true);
    }
    if ($updateState === 'pending') {
        // Recreate assets only for an update that is actually going to run.
        rrmdir(Video::getStoragePath() . 'cache');
        $logfile = Video::getStoragePath() . 'avideo.';
        foreach (['log', 'js.log'] as $extension) {
            if (file_exists($logfile . $extension)) {
                unlink($logfile . $extension);
                _error_log('avideo.' . $extension . ' deleted by update');
            }
        }
        try {
            executeAVideoDatabaseUpdate($global['systemRootPath'] . 'updatedb/' . $_POST['updateFile']);
            // Preserve the original bootstrap steps for installations before 1.1.
            if ($config->currentVersionLowerThen('1.0')) {
                if ($global['mysqli']->query('DELETE FROM configurations WHERE id = 1') !== true ||
                    $global['mysqli']->query("INSERT INTO configurations (id, video_resolution, users_id, version, created, modified) VALUES (1, '426:240', " . User::getId() . ", '1.0', now(), now())") !== true) {
                    throw new RuntimeException($global['mysqli']->error);
                }
            }
            if ($config->currentVersionEqual('1.0')) {
                if ($global['mysqli']->query("UPDATE configurations SET users_id = " . User::getId() . ", version = '1.1', webSiteTitle = '{$global['webSiteTitle']}', language = '{$global['language']}', contactEmail = '{$global['contactEmail']}', modified = now() WHERE id = 1") !== true) {
                    throw new RuntimeException($global['mysqli']->error);
                }
            }
        } catch (\Throwable $th) {
            _error_log('Database update ' . $_POST['updateFile'] . ' failed: ' . $th->getMessage(), AVideoLog::$ERROR);
            $updateError = __('The database update failed. Check the server log before retrying.');
        }
    }
    if ($updateError === '') {
        // Post/Redirect/Get also handles an already completed update without a 403.
        header('Location: ' . $global['webSiteRootURL'] . 'update?done=1', true, 303);
        exit;
    }
}
$versionOverview = getAVideoUpdateOverview($global['systemRootPath']);
$_page = new Page(array('Update AVideo System'), 'system-update-page');
$_page->setExtraStyles(['view/css/update.css']);
?>
<div class="container-fluid">
    <div class="update-content">
        <?php require $global['systemRootPath'] . 'view/update.version.php'; ?>
        <?php
        if ($updateError !== '') {
            echo '<div class="alert alert-danger">' . htmlspecialchars($updateError, ENT_QUOTES, 'UTF-8') . '</div>';
        }
            if (!empty($updateFiles)) {
        ?>
                <div class="alert alert-warning">
                    <form method="post" class="form-compact well form-horizontal">
                        <fieldset>
                            <legend><?php echo __('Database updates'); ?></legend>
                            <label for="updateFile" class="sr-only"><?php echo __("Select the update"); ?></label>
                            <select class="form-control input-lg selectpicker" data-width="fit" name="updateFile" id="updateFile" required autofocus>
                                <?php
                                $disabled = '';
                                foreach ($updateFiles as $value) {
                                    echo "<option value=\"{$value['filename']}\" {$disabled}>Version {$value['version']}</option>";
                                    $disabled = "disabled";
                                } ?>
                            </select>
                            <?php printf(__("We detected a total of %s pending updates, if you want to do it now click (Update Now) button"), "<strong class='badge'>" . count($updateFiles) . "</strong>"); ?>
                            <hr>
                            <button type="submit" class="btn btn-warning btn-lg center-block"> <i class="fa-solid fa-arrows-rotate"></i> <?php echo __("Update Now"); ?> </button>
                        </fieldset>
                    </form>
                </div>

                <script>
                    $(document).ready(function() {
                        try {
                            $('#updateFile').selectpicker();
                        } catch (error) {
                            console.warn('selectpicker not found, ignoring');
                        }
                    });
                </script>
            <?php
            } elseif ($version = thereIsAnyRemoteUpdate()) {
            ?>
                <div class="alert alert-warning">
                    <?php printf(__('Database schema %s is available. Update the application files first, then return here to apply pending migrations.'), htmlspecialchars($version->version, ENT_QUOTES, 'UTF-8')); ?>
                    <a target="_blank" href="https://github.com/WWBN/AVideo/wiki/How-to-Update-your-AVideo-Platform" class="btn btn-warning btn-xs" rel="noopener noreferrer"><?php echo __('Update guide'); ?></a>
                </div>
            <?php
            }
        ?>
    </div>
</div>
<?php
$_page->print();
?>
