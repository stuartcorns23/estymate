<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        // A configuration set that publishes delivery, bounce and complaint events to an SNS topic,
        // which posts them to /ses/webhook for the email log.
        'options' => array_filter(['ConfigurationSetName' => env('SES_CONFIGURATION_SET')]),
    ],

    // Optional: only accept SES webhook messages from this SNS topic.
    'ses_webhook' => [
        'topic_arn' => env('SES_WEBHOOK_TOPIC_ARN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Reads uploaded supplier invoices and receipts to fill in expense details.
    // Leave the key blank to turn this off; drag and drop still works.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        // The in-app assistant uses ANTHROPIC_MODEL unless this is set.
        'assistant_model' => env('ANTHROPIC_ASSISTANT_MODEL'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        // Signing secret for the Connect webhook endpoint (events from connected accounts).
        'connect_webhook_secret' => env('STRIPE_CONNECT_WEBHOOK_SECRET'),
        // Optional platform fee taken from each online payment, in basis points (100 = 1%).
        'application_fee_bps' => (int) env('STRIPE_APPLICATION_FEE_BPS', 0),
    ],

];
