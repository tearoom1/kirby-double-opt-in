<?php

$p = 'tearoom1.double-opt-in.';

return [
    $p . 'form.email'           => 'Email address',
    $p . 'form.lists'           => 'Which newsletters would you like to receive?',
    $p . 'form.optional'        => '(optional)',
    $p . 'form.submit'          => 'Subscribe',
    $p . 'form.honeypot'        => 'Please leave this field empty',

    $p . 'field.name'           => 'Name',
    $p . 'field.firstname'      => 'First name',
    $p . 'field.lastname'       => 'Last name',
    $p . 'field.place'          => 'Place',

    $p . 'state.sent'           => 'Almost done: we have sent you an email. Please click the link in it to confirm your subscription.',
    $p . 'state.invalid'        => 'Please check the marked fields.',
    $p . 'state.failed'         => 'Something went wrong. Please try again later.',
    $p . 'state.confirmed'      => 'Thank you, your subscription is confirmed.',
    $p . 'state.expired'        => 'This confirmation link is no longer valid. Please sign up again.',
    $p . 'state.confirming'    => 'Confirming your subscription …',
    $p . 'state.already'       => 'Your subscription is already confirmed.',

    $p . 'error.email'          => 'Please enter a valid email address.',
    $p . 'error.lists'          => 'Please choose at least one newsletter.',
    $p . 'error.required'       => 'Please fill in: {field}.',
    $p . 'error.mail'           => 'The confirmation email could not be sent. Please try again later.',

    $p . 'page.confirm.title'   => 'Confirm your subscription',
    $p . 'page.confirm.text'    => 'Please confirm that you want to receive:',
    $p . 'page.confirm.button'  => 'Confirm subscription',
    $p . 'page.confirmed.title' => 'Thank you',
    $p . 'page.confirmed.text'  => 'Your subscription is confirmed.',
    $p . 'page.expired.title'   => 'Link no longer valid',
    $p . 'page.expired.text'    => 'This confirmation link has expired or has already been used. Please sign up again.',
    $p . 'page.already.title'  => 'Already confirmed',
    $p . 'page.already.text'   => 'Your subscription is already confirmed.',
    $p . 'page.failed.title'    => 'Not confirmed yet',
    $p . 'page.failed.text'     => 'Your subscription could not be saved right now. Please open the link from the email again later.',
    $p . 'page.back'            => 'Back to the website',

    $p . 'mail.subject'         => 'Please confirm your subscription – {site}',
    $p . 'mail.greeting'        => 'Hello',
    $p . 'mail.intro'           => 'Thank you for signing up for the newsletter of {site}:',
    $p . 'mail.action'          => 'Please confirm your subscription with this link:',
    $p . 'mail.button'          => 'Confirm subscription',
    $p . 'mail.fallback'        => 'If the button does not work, open this link:',
    $p . 'mail.expiry'          => 'The link is valid for {days} days.',
    $p . 'mail.ignore'          => 'If you did not sign up, simply ignore this email.',
];
