<?php

return [
    'error' => [
        'input_invalid' => 'Invalid input.',
        'forbidden' => 'You do not have access.',
        'manager_only' => 'Only the head office technical manager is allowed.',
        'not_found' => 'Report not found.',
        'not_activated' => 'Activate the report first.',
        'max_active' => 'You can activate at most :max reports.',
        'function_invalid' => 'Invalid report name; allowed: :names',
        'channel_not_allowed' => 'Only these channels are allowed: :channels',
        'params_missing' => 'Missing required params: :keys',
    ],
    'status' => [
        'sent' => 'Sent',
        'failed' => 'Delivery failed',
        'empty' => 'Nothing to send',
        'denied' => 'Sending is not allowed (access, mobile number or inactive report)',
    ],
    'attempt' => [
        'no_email' => 'No valid email address',
        'no_mobile' => 'No mobile number',
        'send_failed' => 'Delivery failed',
    ],
    'more' => 'and :count more',
];
