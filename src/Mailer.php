<?php

namespace TearoomOne\DoubleOptIn;

use Throwable;

/**
 * Sends the confirmation mail through Kirby's mailer with the
 * `emails/double-opt-in/confirm` templates (text and HTML).
 */
class Mailer
{
    public function __construct(
        protected Config $config,
        protected Texts $texts,
        protected Lists $lists
    ) {
    }

    /**
     * The link to the manage page, with the `emails/double-opt-in/manage` templates
     *
     * @return bool false if the mail could not be sent
     */
    public function sendManageLink(Signup $request, string $link): bool
    {
        $kirby    = $this->config->kirby();
        $language = $request->language;
        $from     = $this->config->get('from') ?? 'no-reply@' . ($kirby->environment()->host() ?: 'localhost');
        $site     = $kirby->site()->title()->value();

        try {
            $kirby->email([
                'template' => 'double-opt-in/manage',
                'from'     => $from,
                'fromName' => $this->config->get('fromName') ?? $site,
                'replyTo'  => $this->config->get('replyTo') ?? $from,
                'to'       => $request->email,
                'subject'  => $this->texts->get('mail.manage.subject', $language, ['site' => $site]),
                'data'     => [
                    'link'     => $link,
                    'site'     => $site,
                    'hours'    => (int)($this->config->manageExpirySeconds() / 3600),
                    'language' => $this->texts->language($language),
                    'texts'    => $this->texts,
                ],
            ]);
        } catch (Throwable $e) {
            error_log('[double-opt-in] Manage mail failed: ' . $e->getMessage());
            return false;
        }

        return true;
    }

    /**
     * @return bool false if the mail could not be sent
     */
    public function sendConfirmation(Signup $signup, string $link): bool
    {
        $kirby    = $this->config->kirby();
        $language = $signup->language;
        $from     = $this->config->get('from') ?? 'no-reply@' . ($kirby->environment()->host() ?: 'localhost');
        $site     = $kirby->site()->title()->value();

        $data = [
            'link'     => $link,
            'site'     => $site,
            'lists'    => array_map(fn ($key) => $this->lists->label($key, $language), $signup->lists),
            'fields'   => $signup->fields,
            'days'     => (int)$this->config->get('expiry', 7),
            'language' => $this->texts->language($language),
            'texts'    => $this->texts,
        ];

        try {
            $kirby->email([
                'template' => 'double-opt-in/confirm',
                'from'     => $from,
                'fromName' => $this->config->get('fromName') ?? $site,
                'replyTo'  => $this->config->get('replyTo') ?? $from,
                'to'       => $signup->email,
                'subject'  => $this->texts->get('mail.subject', $language, ['site' => $site]),
                'data'     => $data,
            ]);
        } catch (Throwable $e) {
            error_log('[double-opt-in] Confirmation mail failed: ' . $e->getMessage());
            return false;
        }

        return true;
    }
}
