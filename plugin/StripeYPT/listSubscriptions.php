<?php
require_once '../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';

if (!User::isLogged()) {
    gotToLoginAndComeBackHere('Please login first');
}

AVideoEditor::printPage('StripeYPT', 'fab fa-stripe-s', array(
    'stripeSubscriptions' => array('fas fa-sync-alt', __('Subscriptions'), function () {
        AVideoEditor::printEditor(array(
            'name' => 'stripeSubscriptions',
            'url' => 'plugin/StripeYPT/',
            'endpoints' => array('list' => 'listSubscriptions.json.php', 'remove' => 'listSubscriptionsCancel.json.php'),
            'deleteTitle' => __('Cancel subscription'),
            'deleteIcon' => 'fas fa-ban',
            'deleteMessage' => __('Cancel the subscription of {user}? Stripe stops the next charges immediately. This cannot be undone.'),
            'deletedMessage' => __('Subscription canceled'),
            'order' => array(array(4, 'desc')),
            'filters' => array(
                'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_SELECT, 'options' => StripeYPT::getListSubscriptionsStatus()),
            ),
            'columns' => array(
                'user' => array('title' => __('User'), 'type' => 'main', 'photo' => 'photo', 'sub' => array('email')),
                'plan' => array('title' => __('Plan'), 'type' => 'main', 'sub' => array('stripe_plan')),
                'value' => array('title' => __('Value'), 'type' => 'price', 'text' => 'value_text', 'sub' => array('interval')),
                'found' => array('title' => __('Active on this site'), 'type' => 'bool'),
                'created' => array('title' => __('Created'), 'type' => 'timestamp'),
                'next_charge' => array('title' => __('Next charge'), 'type' => 'timestamp'),
                'id' => array('title' => __('Stripe ID'), 'type' => 'text', 'sub' => array('metadata')),
            ),
        ));
    }),
), array('title' => 'Stripe Subscriptions'));
