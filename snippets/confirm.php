<?php
/**
 * Only the confirmation part of the form snippet, for pages whose signup
 * form is not the plugin's own (a Uniform form with `returnUrl`).
 * It shows nothing unless the page was opened from a confirmation link.
 *
 * snippet('double-opt-in/confirm', ['id' => 'newsletter']);
 */
snippet('double-opt-in/form', ['id' => $id ?? 'newsletter', 'class' => $class ?? null, 'form' => false]);
