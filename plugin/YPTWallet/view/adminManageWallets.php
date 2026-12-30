<?php
require_once '../../../videos/configuration.php';

if (!User::isAdmin()) {
    forbiddenPage(__('You can not manage wallets'));
}
AVideoPlugin::loadPluginIfEnabled('YPTWallet');
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('YPTWallet', 'fas fa-wallet', array(
    'wallets' => array('fas fa-wallet', __('Wallets'), function () {
        AVideoEditor::printEditor(array(
            'name' => 'wallets',
            'url' => 'plugin/YPTWallet/view/',
            'endpoints' => array('list' => 'users.json.php', 'save' => 'saveBalance.php'),
            'legacyResponse' => true,
            'serverSide' => true,
            'canCreate' => false,
            'canDelete' => false,
            'icon' => 'fas fa-coins',
            'editTitle' => __('Edit Balance'),
            'rowTitle' => '{user}',
            'order' => array(array(2, 'desc')),
            'actions' => array('history' => array('fas fa-history', __('History'))),
            'fields' => array(
                'user_id' => array('name' => 'users_id', 'type' => AVideoEditor::TYPE_HIDDEN),
                'user' => array('label' => __('User'), 'attributes' => array('readonly' => 'readonly', 'placeholder' => __('Choose a user in the list'))),
                'balance' => array('label' => __('Balance'), 'type' => AVideoEditor::TYPE_NUMBER, 'short' => false, 'required' => true, 'attributes' => array('step' => 'any'), 'help' => __('This replaces the current balance and is recorded in the history.')),
            ),
            'columns' => array(
                'user' => array('title' => __('User'), 'type' => 'main', 'photo' => 'photo', 'sub' => array('name')),
                'email' => __('E-mail'),
                'balance' => array('title' => __('Balance'), 'text' => 'balance_formated', 'className' => 'content-editor-price'),
            ),
        ));
        ?>
        <script type="text/javascript">
            avideoEditor.extend('wallets', {
                onAction: function (name, row) {
                    document.location = webSiteRootURL + 'plugin/YPTWallet/view/history.php?users_id=' + encodeURIComponent(row.user_id);
                },
                onSaved: function (response) {
                    $('.walletBalance').text(response.walletBalance);
                }
            });
        </script>
        <?php
    }),
), array(
    'title' => 'Manage Wallets',
    'actions' => '<span class="label label-default">' . __('Total Site Balance') . ': ' . YPTWallet::getTotalBalanceText() . '</span>'
        . '<a href="' . $global['webSiteRootURL'] . 'plugin/YPTWallet/view/export.php" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-file-export" aria-hidden="true"></i> ' . __('Exports') . '</a>',
));
