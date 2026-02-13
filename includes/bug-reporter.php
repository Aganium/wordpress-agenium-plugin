<?php
/**
 * Agenium Bug Reporter - Fire and forget bug reporting.
 */

function agenium_report_bug($severity, $error_type, $error_code, $message, $context = array()) {
    $token = defined('AGENIUM_BUG_REPORT_TOKEN') ? AGENIUM_BUG_REPORT_TOKEN : getenv('BUG_REPORT_TOKEN');
    if (empty($token)) return;

    $server = defined('AGENIUM_BUG_REPORT_URL') ? AGENIUM_BUG_REPORT_URL : (getenv('BUG_REPORT_URL') ?: 'http://130.185.123.153:3100');

    $body = json_encode(array(
        'source' => 'agenium',
        'severity' => $severity,
        'errorType' => $error_type,
        'errorCode' => $error_code,
        'message' => $message,
        'service' => 'wordpress-agenium-plugin',
        'version' => '0.1.0',
        'context' => $context,
    ));

    wp_remote_post($server . '/api/bug-reports', array(
        'body' => $body,
        'headers' => array(
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $token,
        ),
        'timeout' => 5,
        'blocking' => false,
    ));
}
