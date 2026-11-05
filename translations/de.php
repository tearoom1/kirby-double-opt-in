<?php

$p = 'tearoom1.double-opt-in.';

return [
    $p . 'form.email'           => 'E-Mail-Adresse',
    $p . 'form.lists'           => 'Welche Newsletter möchten Sie erhalten?',
    $p . 'form.optional'        => '(optional)',
    $p . 'form.submit'          => 'Anmelden',
    $p . 'form.honeypot'        => 'Dieses Feld bitte leer lassen',

    $p . 'field.name'           => 'Name',
    $p . 'field.firstname'      => 'Vorname',
    $p . 'field.lastname'       => 'Nachname',
    $p . 'field.place'          => 'Wohnort',

    $p . 'state.sent'           => 'Fast geschafft: Wir haben Ihnen eine E-Mail geschickt. Bitte bestätigen Sie die Anmeldung über den Link darin.',
    $p . 'state.invalid'        => 'Bitte prüfen Sie die markierten Felder.',
    $p . 'state.failed'         => 'Etwas hat nicht geklappt. Bitte versuchen Sie es später noch einmal.',
    $p . 'state.confirmed'      => 'Danke, Ihre Anmeldung ist bestätigt.',
    $p . 'state.expired'        => 'Dieser Bestätigungslink gilt nicht mehr. Bitte melden Sie sich noch einmal an.',
    $p . 'state.confirming'    => 'Ihre Anmeldung wird bestätigt …',
    $p . 'state.already'       => 'Ihre Anmeldung ist bereits bestätigt.',

    $p . 'error.email'          => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.',
    $p . 'error.lists'          => 'Bitte wählen Sie mindestens einen Newsletter.',
    $p . 'error.required'       => 'Bitte ausfüllen: {field}.',
    $p . 'error.mail'           => 'Die Bestätigungs-E-Mail konnte nicht gesendet werden. Bitte versuchen Sie es später noch einmal.',

    $p . 'page.confirm.title'   => 'Anmeldung bestätigen',
    $p . 'page.confirm.text'    => 'Bitte bestätigen Sie, dass Sie Folgendes erhalten möchten:',
    $p . 'page.confirm.button'  => 'Anmeldung bestätigen',
    $p . 'page.confirmed.title' => 'Danke',
    $p . 'page.confirmed.text'  => 'Ihre Anmeldung ist bestätigt.',
    $p . 'page.expired.title'   => 'Link nicht mehr gültig',
    $p . 'page.expired.text'    => 'Dieser Bestätigungslink ist abgelaufen oder wurde schon verwendet. Bitte melden Sie sich noch einmal an.',
    $p . 'page.already.title'  => 'Bereits bestätigt',
    $p . 'page.already.text'   => 'Ihre Anmeldung ist bereits bestätigt.',
    $p . 'page.failed.title'    => 'Noch nicht bestätigt',
    $p . 'page.failed.text'     => 'Ihre Anmeldung konnte gerade nicht gespeichert werden. Bitte öffnen Sie den Link aus der E-Mail später noch einmal.',
    $p . 'page.back'            => 'Zurück zur Website',

    $p . 'mail.subject'         => 'Bitte bestätigen Sie Ihre Anmeldung – {site}',
    $p . 'mail.greeting'        => 'Guten Tag',
    $p . 'mail.intro'           => 'Danke für Ihre Anmeldung zum Newsletter von {site}:',
    $p . 'mail.action'          => 'Bitte bestätigen Sie die Anmeldung mit diesem Link:',
    $p . 'mail.button'          => 'Anmeldung bestätigen',
    $p . 'mail.fallback'        => 'Falls der Knopf nicht funktioniert, öffnen Sie diesen Link:',
    $p . 'mail.expiry'          => 'Der Link ist {days} Tage gültig.',
    $p . 'mail.ignore'          => 'Wenn Sie sich nicht angemeldet haben, können Sie diese E-Mail einfach ignorieren.',
];
