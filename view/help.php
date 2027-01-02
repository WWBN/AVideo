<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

$_page = new Page(array('Help'));
?>
<div class="container-fluid">
    <div class="panel panel-default content-reading">
        <div class="panel-heading content-page-header">
            <h1 class="content-heading"><i class="fas fa-book-open text-primary" aria-hidden="true"></i> <span><?php echo __("User-manual of");
                echo " ";
                echo $config->getWebSiteTitle(); ?></span></h1>
        </div>
        <div class="panel-body">
            <?php echo AVideoPlugin::getHelpToc(); ?>
            <ul>
                <li><a href="#Videoshelp"><?php echo __('Videos'); ?></a></li>
            </ul>
            <p><?php echo __('Here you can find help, how this platform works.'); ?></p>
            <?php if (User::isAdmin()) { ?>
                <h2><?php echo __('Admin\'s manual'); ?></h2>
                <p><?php echo __('Only you can see this, because you are an admin.'); ?></p>
                <?php
                $serverInfoUnavailable = __('n/a');
                $serverInfoTitle = htmlspecialchars(__('Server info'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                try {
                    $serverInfoDatabase = $global['mysqli']->server_info ?? $serverInfoUnavailable;
                } catch (Throwable $th) {
                    $serverInfoDatabase = $serverInfoUnavailable;
                }
                $serverInfoDisk = $serverInfoUnavailable;
                try {
                    $serverInfoDir = getVideosDir();
                    $serverInfoFree = @disk_free_space($serverInfoDir);
                    $serverInfoTotal = @disk_total_space($serverInfoDir);
                    if ($serverInfoFree !== false && $serverInfoTotal > 0) {
                        $serverInfoDisk = humanFileSize($serverInfoFree) . ' (' . sprintf('%.2f', $serverInfoFree / $serverInfoTotal * 100) . '%)';
                    }
                } catch (Throwable $th) {
                    $serverInfoDisk = $serverInfoUnavailable;
                }
                try {
                    $serverInfoWritable = @is_writable(getVideosDir()) ? __('Yes') : __('No');
                } catch (Throwable $th) {
                    $serverInfoWritable = $serverInfoUnavailable;
                }
                $serverInfoUrl = $serverInfoUnavailable;
                $serverInfoParts = parse_url($global['webSiteRootURL'] ?? '');
                if (!empty($serverInfoParts['host']) && in_array(strtolower($serverInfoParts['scheme'] ?? ''), ['http', 'https'], true)) {
                    $serverInfoUrl = $serverInfoParts['scheme'] . '://' . $serverInfoParts['host']
                        . (isset($serverInfoParts['port']) ? ':' . $serverInfoParts['port'] : '')
                        . ($serverInfoParts['path'] ?? '/');
                }
                $serverInfoValues = [
                    'AVideo ' . __('Version') => trim($config->getVersion()),
                    __('PHP') => PHP_VERSION,
                    __('Web server') => $_SERVER['SERVER_SOFTWARE'] ?? $serverInfoUnavailable,
                    __('Database') => $serverInfoDatabase,
                    __('Free disk space') => $serverInfoDisk,
                    __('Videos folder writable') => $serverInfoWritable,
                    __('Site URL') => $serverInfoUrl,
                ];
                $serverInfoLines = [];
                foreach ($serverInfoValues as $serverInfoLabel => $serverInfoValue) {
                    if (!is_scalar($serverInfoValue) || trim((string) $serverInfoValue) === ''
                        || preg_match('/[@\r\n]|%40|(?:password|secret|(?:api[_-]?)?key|salt)\s*[:=]/i', (string) $serverInfoValue)) {
                        $serverInfoValue = $serverInfoUnavailable;
                    }
                    $serverInfoLines[] = $serverInfoLabel . ': ' . $serverInfoValue;
                }
                $serverInfoText = implode("\n", $serverInfoLines);
                ?>
                <div class="panel panel-default">
                    <div class="panel-heading">
                        <h3 class="panel-title"><?php echo $serverInfoTitle; ?></h3>
                    </div>
                    <div class="panel-body">
                        <div class="form-group">
                            <textarea id="serverInfoText" class="form-control" readonly rows="7" wrap="soft" aria-label="<?php echo $serverInfoTitle; ?>"><?php echo htmlspecialchars($serverInfoText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
                        </div>
                        <button type="button" id="serverInfoCopy" class="btn btn-primary">
                            <i class="fas fa-copy" aria-hidden="true"></i> <?php echo htmlspecialchars(__('Copy to clipboard'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                        </button>
                        <span class="small" role="status" aria-live="polite" id="serverInfoCopied" data-success="<?php echo htmlspecialchars(__('Copied'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" data-failure="<?php echo htmlspecialchars(__('Please copy the selected text manually.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"></span>
                    </div>
                </div>
                <h3><?php echo __('Settings and plugins'); ?></h3>
                <p><?php echo __('The default'); ?> <a href='<?php echo $global['webSiteRootURL']; ?>siteConfigurations'><?php echo __('site config'); ?></a>, <?php echo __('you can find on the menu-point. But there are more settings avaible; go to the'); ?> <a href='<?php echo $global['webSiteRootURL']; ?>plugins'><?php echo __('plugins'); ?></a> <?php echo __('and check the'); ?> "CustomiseAdvanced"<?php echo __('-Plugin'); ?>.</p>
                <p><?php echo __('Like on a lot of plugins, on the right site, you will find a button'); ?> "<i class="fa-solid fa-pen-to-square"></i><?php echo __('Edit parameters'); ?>". <?php echo __('This button is always a click worth'); ?>.</p>
                <p><?php echo __('Also, when you activate a plugin and you see a button "Install Tables", press it at least once, if you never press it, this can cause bugs!'); ?></p>
                <hr />
                <h3><?php echo __('Update via git'); ?></h3>
                <p><?php echo __('This project is in a fast development. If you have done your setup via git (like in the howto\'s), you can update very easy!'); ?></p>
                <p><?php echo __('In the shell, go to the avideo-folder and type "git pull" there. Or, for copy-paste'); ?>: <code>cd <?php echo $global['systemRootPath']; ?>; git pull</code> . </p>
                <p><?php echo __('It can be, that you will need a database-update after. For this, go as admin to the menu-point'); ?> "<a href='<?php echo $global['webSiteRootURL']; ?>update'><?php echo __('Update version'); ?></a>".</p>
                <p><?php echo __('Done'); ?>!</p>
                <hr />
                <h3><?php echo __('Update via ftp/files'); ?></h3>
                <p><?php echo __('Download this file'); ?>: <a href="https://github.com/WWBN/AVideo/archive/master.zip">https://github.com/WWBN/AVideo/archive/master.zip</a> (<?php echo __('always the newest'); ?>).</p>
                <p><?php echo __('Unzip and upload/replace <b>all</b> of the files. Only the videos folder should stay untouched.'); ?></p>
                <p><?php echo __('It can be, that you will need a database-update after. For this, go as admin to the menu-point'); ?> "<a href='<?php echo $global['webSiteRootURL']; ?>update'><?php echo __('Update version'); ?></a>".</p>
                <p><?php echo __('Done'); ?>!</p>
                <hr />
                <h3><?php echo __('Issues on github'); ?></h3>
                <p><?php echo __('If you want to tell us, what is not working for you, this is great and helps us, to make the software more stable.'); ?></p>
                <p><?php echo __('Some information can help us, to find your problem faster'); ?>:</p>
                <ul>
                    <li><?php echo __('Content of'); ?> <a href='<?php echo $global['webSiteRootURL']; ?>videos/avideo.log'>videos/avideo.log</a></li>
                    <li><?php echo __('Content of'); ?> <a href='<?php echo $global['webSiteRootURL']; ?>videos/avideo.js.log'>videos/avideo.js.log</a></li>
                    <li><?php echo __('If public: your domain, so we can see the error directly'); ?></li>
                </ul>
                <p><?php echo __('If you can, clear the log-files, reproduce the error and send them. This helps to reduce old or repeating information.'); ?></p>
                <hr />
            <?php } ?>
            <h2 id='Videoshelp'><?php echo __('Videos'); ?></h2>
            <p><?php echo __('Here you find information about how to handle videos.'); ?></p>
            <h3><?php echo __('Add videos'); ?></h3>
            <p><?php echo __('There are various kinds of media you can integrate here. They are working different'); ?>:</p>
            <div class="table-responsive">
                <table class='table table-striped'>
                <thead>
                    <tr>
                        <th><?php echo __('Mediatype'); ?></th>
                        <th><?php echo __('How to set'); ?></th>
                        <th><?php echo __('Notes'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?php echo __('Audio'); ?></td>
                        <td><?php echo __('Via encoder or direct upload'); ?></td>
                        <td><?php echo __('Via encoder, most formats are possible, but you need to enable the Extract audio-option. With direct upload, only MP3 and OGG is allowed'); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo __('Video'); ?></td>
                        <td><?php echo __('Via encoder or direct upload'); ?></td>
                        <td><?php echo __('Via encoder, most formats are possible. With direct upload, only MP4 is allowed'); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo __('Embedded'); ?></td>
                        <td><?php echo __('My videos->Embed a video link->Embedded'); ?></td>
                        <td><?php echo __('Only direct mp3- or ogg-files - if you download it with the link, it should be a movie-file. No google-drive or stream-hoster. Also, do not mix https and http.'); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo __('Direct audio-link (mp3 or ogg)'); ?></td>
                        <td><?php echo __('My videos->Embed a video link->Choose Direct audio-link (mp3 or ogg)'); ?></td>
                        <td><?php echo __('Only direct mp3- or ogg-files - if you download it with the link, it should be a movie-file. No google-drive or stream-hoster. Also, do not mix https and http.'); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo __('Direct video-link (mp4)'); ?></td>
                        <td><?php echo __('My videos->Embed a video->Choose Direct video-link (mp4)'); ?></td>
                        <td><?php echo __('Only direct mp4-files - if you download it with the link, it should be a movie-file. No google-drive or stream-hoster. Also, do not mix https and http.'); ?></td>
                    </tr>
                </tbody>
                </table>
            </div>
            <hr />
            <h3><?php echo __('Edit videos'); ?></h3>
            <p><?php echo __('After you add any kind of video, you can find it in'); ?> <?php echo __('My videos'); ?></p>
            <p><?php echo __('On the right site, you find various symbols'); ?>, <i class="fa-solid fa-pen-to-square"></i> <?php echo __('means edit'); ?>.</p>
            <p><?php echo __('There, you can set'); ?></p>
            <ul>
                <li><?php echo __('Preview-picture and gif'); ?></li>
                <li><?php echo __('Title and description'); ?></li>
                <li><?php echo __('Category'); ?></li>
                <li><?php echo __('Next video'); ?></li>
            </ul>
            <p><?php echo __('With the other options, you can delete, rotate and promote a video'); ?></p>
            <hr />
            <h3><?php echo __('Use a video as a ad'); ?></h3>
            <p><?php echo __('To use a video as a ad, go to'); ?> <?php echo __('My videos'); ?> -> <i class="fa-solid fa-pen-to-square"></i><?php echo __('Edit-symbol and enable Create an Advertising'); ?>.</p>
            <p><?php echo __('After enabling this, you can directly set some options, like the name, link and active categorie for example.'); ?></p>
            <p><?php echo __('When the video is saved like this, it will show up under the menu-point'); ?> <?php echo __('Video Advertising'); ?><?php echo __(', where you can edit the ad-options'); ?>.</p>


            <?php
            echo AVideoPlugin::getHelp();
            ?>


        </div>
    </div>
</div><!--/.container-->

<?php if (User::isAdmin()) { ?>
<script>
document.getElementById('serverInfoCopy').addEventListener('click', async function () {
    const field = document.getElementById('serverInfoText');
    const status = document.getElementById('serverInfoCopied');
    status.textContent = '';
    let copied = false;
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && typeof copyToClipboard === 'function') {
        try {
            copied = (await copyToClipboard($('#serverInfoText').val())) !== false;
        } catch (error) {
            copied = false;
        }
    }
    if (!copied) {
        field.focus();
        field.select();
        try {
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        }
        if (copied) {
            this.focus();
        }
    }
    status.textContent = copied ? status.dataset.success : status.dataset.failure;
});
</script>
<?php } ?>

<?php
$_page->print();
?>
