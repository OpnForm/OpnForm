<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'These credentials do not match our records.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'oidc_txt_missing' => 'The TXT record was not found. Check the host and value, then allow time for DNS propagation and try again.',
    'oidc_domain_changed' => 'The domain changed. Refresh the page and try again.',
    'oidc_domain_verification_required' => 'Ask your workspace administrator to verify the SSO domain.',
    'oidc_linked_subject' => 'A new SSO sign-in method was added to your account',
    'oidc_linked_intro' => 'You can now sign in to your account using single sign-on (SSO) for :domain.',
    'oidc_linked_help' => 'If you did not link this sign-in method, contact support immediately.',
    'password_disabled' => 'Password-based login is disabled. Please use OIDC authentication.',
    'blocked' => 'Your account has been blocked. Please contact support.',
    'verification_throttle' => 'Too many attempts. Please try again in :seconds seconds.',
    'invite_invalid' => 'Invite token is invalid.',
    'invite_expired' => 'Invite token has expired.',
    'verification_expired' => 'Invalid or expired verification session. Please log in again.',
    'verification_invalid' => 'Invalid verification code. Please try again.',
    'agree_terms' => 'Please agree with the terms and conditions.',
    'safe_account_name' => 'Please enter a name without links or HTML.',
    'max_password_length' => 'The password is too long. Please use a shorter password.',
];
