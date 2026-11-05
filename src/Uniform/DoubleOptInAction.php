<?php

namespace Uniform\Actions;

use Kirby\Cms\App;
use TearoomOne\DoubleOptIn\OptIn;

/**
 * Uniform action: starts the double opt-in for a Uniform form.
 * Uniform's own guards (honeypot, CSRF) protect the form, so the
 * plugin's spam check is skipped here.
 *
 * $form->doubleOptInAction([
 *     'lists'      => ['news', 'events'], // offered list keys, default all
 *     'emailField' => 'email',
 *     'listsField' => 'lists',
 *     'returnUrl'  => $page->url(),      // confirmation link back here; the page needs snippet('double-opt-in/confirm')
 *     'anchor'     => 'newsletter',      // element ID the confirmation link scrolls to
 * ]);
 */
class DoubleOptInAction extends Action
{
    public function perform()
    {
        $kirby = App::instance();
        $optIn = OptIn::for($kirby);

        // Declared Uniform fields first, the raw request for undeclared ones like lists[]
        $input = [...$kirby->request()->body()->toArray(), ...$this->form->data('', '', false)];

        $emailField = $this->option('emailField', 'email');
        $listsField = $this->option('listsField', 'lists');

        $input['email'] = $input[$emailField] ?? '';
        $input['lists'] = (array)($input[$listsField] ?? []);

        $options = [
            'checkSpam' => false,
            'language'  => $this->option('language', $kirby->language()?->code()),
            // Only with a page that shows snippet('double-opt-in/confirm') or the form
            'returnUrl' => $this->option('returnUrl'),
            'anchor'    => $this->option('anchor'),
        ];

        if ($this->option('lists') !== null) {
            $options['lists'] = (array)$this->option('lists');
        }

        $result = $optIn->request($input, $options);

        if ($result->ok() === true) {
            return;
        }

        // Uniform shows one message per field; report the first one
        foreach ($result->errors as $field => $message) {
            $this->fail($message, $field === 'email' ? $emailField : ($field === 'lists' ? $listsField : $field));
        }

        $this->fail($optIn->texts->get('state.failed', $options['language']));
    }
}
