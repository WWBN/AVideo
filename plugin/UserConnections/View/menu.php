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
    <div id="connectionMenu-toolbar-overlay">
        <ul class="list-group blur-background" id="connectionList">
            <!-- Dynamic list of connections will be populated here -->
        </ul>
    </div>
</nav>
