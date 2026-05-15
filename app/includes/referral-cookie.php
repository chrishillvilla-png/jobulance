<?php

if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

function captureReferralCookie(): void
{
    $ref = trim($_GET['ref'] ?? '');

    if ($ref === '') {
        return;
    }

    $ref = preg_replace('/[^a-zA-Z0-9]/', '', $ref);

    if ($ref === '') {
        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Last referral wins
    |--------------------------------------------------------------------------
    | If visitor comes through another referral link later,
    | the newer referral code replaces the old one.
    */

    setcookie(
        'jobulance_ref',
        $ref,
        time() + (60 * 60 * 24 * 30),
        '/',
        '',
        false,
        true
    );

    $_COOKIE['jobulance_ref'] = $ref;
}

function getReferralCookie(): string
{
    return trim($_COOKIE['jobulance_ref'] ?? '');
}

function clearReferralCookie(): void
{
    setcookie(
        'jobulance_ref',
        '',
        time() - 3600,
        '/',
        '',
        false,
        true
    );

    unset($_COOKIE['jobulance_ref']);
}