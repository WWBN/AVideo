<?php
if(!User::isLogged()){
    return false;
}
if (isIframe() || isConfirmationPage() || isEmbed() || !empty($global['connectionAdded'])) {
    return false;
}
$global['connectionAdded'] = 1;
?>
<link href="<?php echo getURL('plugin/UserConnections/View/menu.css'); ?>" rel="stylesheet" type="text/css" />
<script src="<?php echo getURL('plugin/UserConnections/View/menu.js'); ?>"></script>
<nav id="connectionMenu-toolbar" role="navigation">
    <button type="button"
        id="connectionMenu-toolbar-toggle"
        class="connectionMenu-toolbar-toggle btn btn-primary"
        aria-controls="connectionMenu-toolbar-overlay"
        aria-expanded="false"
        data-toggle="tooltip"
        data-trigger="hover"
        title="<?php echo __('Friends'); ?>"
        data-placement="right" onclick="toggleConnectionMenu();">
        <span class="sr-only"><?php echo __('Friends'); ?></span>
        <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <g class="connectionMenu-friends">
                <circle cx="9" cy="8" r="3.5"/>
                <path d="M2 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.2a5 5 0 0 1 4 4.9v.9"/>
            </g>
            <path class="connectionMenu-close" d="M6 6l12 12M18 6 6 18"/>
        </svg>
    </button>
    <div id="connectionMenu-toolbar-overlay" class="panel panel-default">
        <header class="connectionMenu-header">
            <h2 id="connectionMenu-title"><?php echo __('Friends'); ?></h2>
            <span class="connectionMenu-count badge"></span>
            <?php if (empty($advancedCustom->removeBrowserChannelLinkFromMenu)) { ?>
                <a class="connectionMenu-browse" href="<?php echo $global['webSiteRootURL']; ?>channels"
                    title="<?php echo __('Browse Channels'); ?>" data-toggle="tooltip" data-placement="bottom">
                    <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                    <span class="sr-only"><?php echo __('Browse Channels'); ?></span>
                </a>
            <?php } ?>
            <label class="connectionMenu-search hidden">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" class="form-control" autocomplete="off"
                    placeholder="<?php echo __('Search'); ?>" aria-label="<?php echo __('Search User'); ?>">
            </label>
        </header>
        <ul id="connectionList" aria-labelledby="connectionMenu-title" aria-busy="true"
            data-chat="<?php echo __('Chat'); ?>" data-call="<?php echo __('Call'); ?>"></ul>
        <div class="connectionMenu-state" role="status">
            <div data-state="loading"><i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i> <?php echo __('Loading...'); ?></div>
            <div data-state="empty" class="hidden">
                <i class="fa-solid fa-user-group connectionMenu-emptyIcon" aria-hidden="true"></i>
                <p><?php echo __('No friends yet'); ?></p>
                <?php if (empty($advancedCustom->removeBrowserChannelLinkFromMenu)) { ?>
                    <a class="btn btn-primary" href="<?php echo $global['webSiteRootURL']; ?>channels"><?php echo __('Browse Channels'); ?></a>
                <?php } ?>
            </div>
            <div data-state="no-match" class="hidden"><?php echo __('No results found!'); ?></div>
            <div data-state="error" class="hidden">
                <p><?php echo __('An error occurred'); ?></p>
                <button class="btn btn-default" type="button"><?php echo __('Try again'); ?></button>
            </div>
        </div>
    </div>
</nav>
