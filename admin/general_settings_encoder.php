<?php
$filter = [
    'useEncoderNetworkRecomendation' => __('Let the encoder network (if configured) choose what is the best encoder to use'),
    'doNotShowEncoderResolutionLow' => __('Do not allow encode in Low resolution'),
    'doNotShowEncoderResolutionSD' => __('Do not allow encode in SD resolution'),
    'doNotShowEncoderResolutionHD' => __('Do not allow encode in HD resolution'),
    'defaultVideoStatus' => __('Default video status'),
];

createTable("CustomizeAdvanced", $filter);
