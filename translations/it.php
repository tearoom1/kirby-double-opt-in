<?php

$p = 'tearoom1.double-opt-in.';

return [
    $p . 'form.email'           => 'Indirizzo e-mail',
    $p . 'form.lists'           => 'Quali newsletter desidera ricevere?',
    $p . 'form.optional'        => '(facoltativo)',
    $p . 'form.submit'          => 'Iscriversi',
    $p . 'form.honeypot'        => 'Lasciare vuoto questo campo',

    $p . 'field.name'           => 'Nome',
    $p . 'field.firstname'      => 'Nome',
    $p . 'field.lastname'       => 'Cognome',
    $p . 'field.place'          => 'Località',

    $p . 'state.sent'           => 'Quasi fatto: Le abbiamo inviato un\'e-mail. La preghiamo di confermare l\'iscrizione tramite il link contenuto.',
    $p . 'state.invalid'        => 'La preghiamo di controllare i campi evidenziati.',
    $p . 'state.failed'         => 'Qualcosa non ha funzionato. La preghiamo di riprovare più tardi.',
    $p . 'state.confirmed'      => 'Grazie, la Sua iscrizione è confermata.',
    $p . 'state.expired'        => 'Questo link di conferma non è più valido. La preghiamo di iscriversi di nuovo.',
    $p . 'state.confirming'    => 'Conferma dell\'iscrizione in corso …',
    $p . 'state.already'       => 'La Sua iscrizione è già confermata.',

    $p . 'error.email'          => 'Inserisca un indirizzo e-mail valido.',
    $p . 'error.lists'          => 'Scelga almeno una newsletter.',
    $p . 'error.required'       => 'Compili il campo: {field}.',
    $p . 'error.mail'           => 'Non è stato possibile inviare l\'e-mail di conferma. La preghiamo di riprovare più tardi.',

    $p . 'page.confirm.title'   => 'Confermi l\'iscrizione',
    $p . 'page.confirm.text'    => 'La preghiamo di confermare che desidera ricevere:',
    $p . 'page.confirm.button'  => 'Conferma iscrizione',
    $p . 'page.confirmed.title' => 'Grazie',
    $p . 'page.confirmed.text'  => 'La Sua iscrizione è confermata.',
    $p . 'page.expired.title'   => 'Link non più valido',
    $p . 'page.expired.text'    => 'Questo link di conferma è scaduto o è già stato usato. La preghiamo di iscriversi di nuovo.',
    $p . 'page.already.title'  => 'Già confermata',
    $p . 'page.already.text'   => 'La Sua iscrizione è già confermata.',
    $p . 'page.failed.title'    => 'Non ancora confermata',
    $p . 'page.failed.text'     => 'Al momento non è stato possibile salvare l\'iscrizione. La preghiamo di riaprire più tardi il link dell\'e-mail.',
    $p . 'page.back'            => 'Torna al sito',

    $p . 'mail.subject'         => 'Confermi la Sua iscrizione – {site}',
    $p . 'mail.greeting'        => 'Buongiorno',
    $p . 'mail.intro'           => 'Grazie per l\'iscrizione alla newsletter di {site}:',
    $p . 'mail.action'          => 'La preghiamo di confermare l\'iscrizione con questo link:',
    $p . 'mail.button'          => 'Conferma iscrizione',
    $p . 'mail.fallback'        => 'Se il pulsante non funziona, apra questo link:',
    $p . 'mail.expiry'          => 'Il link è valido per {days} giorni.',
    $p . 'mail.ignore'          => 'Se non ha richiesto l\'iscrizione, può semplicemente ignorare questa e-mail.',
];
