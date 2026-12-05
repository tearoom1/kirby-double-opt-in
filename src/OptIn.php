<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Cms\App;
use Kirby\Toolkit\V;
use WeakMap;
use TearoomOne\DoubleOptIn\Providers\HttpClient;
use TearoomOne\DoubleOptIn\Providers\ManagesSubscribers;
use TearoomOne\DoubleOptIn\Providers\NeedsLists;
use TearoomOne\DoubleOptIn\Providers\Provider;
use TearoomOne\DoubleOptIn\Providers\ProviderOptIn;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Providers\ProviderFactory;

/**
 * The signup logic in one place. Routes, the Uniform action and the
 * CLI command only call this class.
 */
class OptIn
{
    public readonly Config $config;
    public readonly Texts $texts;
    public readonly Lists $lists;
    public readonly Fields $fields;
    public readonly PendingStore $store;
    public readonly PendingStore $manageStore;
    public readonly SpamGuard $spam;
    public readonly Captcha $captcha;

    protected Provider|null $provider = null;

    /** @var array<int, string>|null */
    protected array|null $problems = null;

    /** @var WeakMap<App, static>|null */
    protected static WeakMap|null $instances = null;

    /**
     * Shared instance for the current Kirby app
     */
    public static function for(App|null $kirby = null): static
    {
        $kirby ??= App::instance();

        static::$instances ??= new WeakMap();

        return static::$instances[$kirby] ??= new static($kirby);
    }

    public function __construct(App|null $kirby = null, protected HttpClient|null $http = null)
    {
        $this->config = new Config($kirby ?? App::instance());
        $this->texts  = new Texts($this->config);
        $this->lists  = new Lists($this->config, $this->texts);
        $this->fields = new Fields($this->config, $this->texts);
        $this->store  = new PendingStore($this->config->storageRoot());
        $this->manageStore = new PendingStore($this->config->storageRoot() . '/manage');
        $this->spam   = new SpamGuard($this->config);
        $this->captcha = new Captcha($this->config);
    }

    /**
     * Validates a submission, stores it and sends the confirmation mail.
     *
     * @param array $input submitted values: email, lists, form fields, honeypot, doi_time
     * @param array $options language, returnUrl, anchor, lists (allowed keys), checkSpam
     */
    public function request(array $input, array $options = []): Result
    {
        $language  = $this->texts->language($options['language'] ?? $input['doi_lang'] ?? null);
        $returnUrl = $this->safeReturnUrl($options['returnUrl'] ?? $input['doi_return'] ?? null);
        $anchor    = $this->safeAnchor($options['anchor'] ?? $input['doi_anchor'] ?? null);

        $this->cleanup();

        // A broken setup must not look like a successful signup
        if ($this->problems() !== []) {
            error_log('[double-opt-in] Configuration: ' . implode(' | ', $this->problems()));
            return new Result('failed', returnUrl: $returnUrl, language: $language, anchor: $anchor);
        }

        // Bots get the same answer as humans
        if (($options['checkSpam'] ?? true) === true && $this->spam->isSpam($input) === true) {
            return new Result('sent', returnUrl: $returnUrl, language: $language);
        }

        $errors = [];

        // Email
        $email = trim((string)(is_scalar($input['email'] ?? null) ? $input['email'] : ''));

        if ($email === '' || mb_strlen($email) > 254 || V::email($email) === false) {
            $errors['email'] = $this->errorMessage('email', $language);
        }

        // Lists: only keys this form offers
        $offered = isset($options['lists']) ? $this->lists->filter((array)$options['lists']) : $this->lists->keys();
        $chosen  = array_values(array_intersect($this->lists->filter((array)($input['lists'] ?? [])), $offered));

        // A single list needs no choice
        if (count($offered) === 1) {
            $chosen = $offered;
        }

        if ($offered !== [] && $chosen === []) {
            $errors['lists'] = $this->errorMessage('lists', $language);
        }

        // Extra fields
        $values = $this->fields->clean($input);

        foreach ($this->fields->missing($values) as $name) {
            $errors[$name] = $this->errorMessage($name, $language);
        }

        if ($errors !== []) {
            return new Result('invalid', $errors, $returnUrl, $language);
        }

        // The captcha last, so a typo in another field does not use it up.
        // Uniform forms (checkSpam false) are protected by Uniform's guards.
        if (($options['checkSpam'] ?? true) === true && ($captchaError = $this->captcha->check($input)) !== null) {
            return new Result('invalid', ['captcha' => $this->texts->get($captchaError, $language)], $returnUrl, $language);
        }

        $signup = new Signup($email, $chosen, $values, $language, $returnUrl, time(), $anchor);

        // The provider runs its own double opt-in: hand over at once
        if ($this->mode() === 'provider') {
            return $this->requestProviderOptIn($signup);
        }

        // A second signup within a few minutes updates the pending one without a new mail
        $existing = $this->store->findByEmail($email);
        $resend   = (int)$this->config->get('resendMinutes', 10) * 60;

        if ($existing !== null) {
            [$file, $previous] = $existing;

            if ($previous->createdAt + $resend > time()) {
                $this->store->updateFile($file, $signup->with(['createdAt' => $previous->createdAt]));
                return new Result('sent', returnUrl: $returnUrl, language: $language);
            }

            $this->store->removeFile($file);
        }

        $token = $this->store->create($signup);

        if ((new Mailer($this->config, $this->texts, $this->lists))->sendConfirmation($signup, $this->link($token, $signup)) === false) {
            $this->store->delete($token);
            return new Result('failed', ['email' => $this->texts->get('error.mail', $language)], $returnUrl, $language);
        }

        $this->config->kirby()->trigger('double-opt-in.request:after', ['signup' => $signup]);

        return new Result('sent', returnUrl: $returnUrl, language: $language);
    }

    /**
     * `plugin` (the plugin confirms, then adds the subscriber as confirmed)
     * or `provider` (the provider sends its own confirmation)
     */
    public function mode(): string
    {
        return (string)$this->config->get('optIn', 'plugin');
    }

    /**
     * What is missing or wrong in the configuration, in plain words.
     * The form shows these in debug mode; signups fail while there are any.
     *
     * @return array<int, string>
     */
    public function problems(): array
    {
        if ($this->problems !== null) {
            return $this->problems;
        }

        $problems = [];
        $mode     = $this->mode();

        if (in_array($mode, ['plugin', 'provider'], true) === false) {
            $problems[] = 'optIn must be "plugin" (the plugin sends the confirmation) or "provider" (the provider sends it), not "' . $mode . '"';
        }

        try {
            $provider = $this->provider();
        } catch (ProviderException $e) {
            $provider   = null;
            $problems[] = $e->getMessage();
        }

        if ($provider !== null && $mode === 'provider') {
            if ($provider instanceof ProviderOptIn === false) {
                $problems[] = 'optIn "provider" is not available for this provider: its own double opt-in does not cover several lists with one confirmation. Use optIn "plugin".';
            } elseif (($problem = $provider->optInProblem()) !== null) {
                $problems[] = $problem;
            }
        }

        if (($problem = $this->captcha->problem()) !== null) {
            $problems[] = $problem;
        }

        if ($provider instanceof NeedsLists && $this->lists->keys() === []) {
            $problems[] = 'This provider needs at least one list: set lists, e.g. [\'news\' => [\'label\' => \'News\', \'group\' => <ID>]]';
        }

        return $this->problems = $problems;
    }

    /**
     * The subscriber a provider receives for a signup. After the plugin's own
     * confirmation, the `proof` option adds time and IP to the provider fields.
     */
    public function subscriber(Signup $signup, int|null $confirmedAt = null, string|null $ip = null): Subscriber
    {
        $fields = $this->fields->map($signup->fields);
        $proof  = (array)$this->config->get('proof', []);

        if ($confirmedAt !== null) {
            if (is_string($proof['confirmedAt'] ?? null) && $proof['confirmedAt'] !== '') {
                $fields[$proof['confirmedAt']] = date((string)($proof['format'] ?? 'Y-m-d H:i:s'), $confirmedAt);
            }

            if ($ip !== null && is_string($proof['ip'] ?? null) && $proof['ip'] !== '') {
                $fields[$proof['ip']] = $ip;
            }
        }

        return new Subscriber(
            email: $signup->email,
            groups: $this->lists->groups($signup->lists),
            fields: $fields,
            language: $signup->language,
            lists: $signup->lists,
            confirmedAt: $confirmedAt,
            ip: $confirmedAt !== null ? $ip : null
        );
    }

    /**
     * IP address of the confirming request, only when `proof.ip` asks for it
     */
    protected function proofIp(): string|null
    {
        $proof = (array)$this->config->get('proof', []);

        if (empty($proof['ip'])) {
            return null;
        }

        $ip = $this->config->kirby()->visitor()->ip();

        return is_string($ip) && $ip !== '' ? $ip : null;
    }

    protected function requestProviderOptIn(Signup $signup): Result
    {
        $provider = $this->provider();

        try {
            /** @var ProviderOptIn $provider checked in problems() */
            $provider->requestOptIn($this->subscriber($signup));
        } catch (ProviderException $e) {
            error_log('[double-opt-in] Provider failed: ' . $e->getMessage());
            return new Result('failed', returnUrl: $signup->returnUrl, language: $signup->language, anchor: $signup->anchor);
        }

        $this->config->kirby()->trigger('double-opt-in.request:after', ['signup' => $signup]);

        return new Result('sent', returnUrl: $signup->returnUrl, language: $signup->language, anchor: $signup->anchor);
    }

    /**
     * The text for a result, with the address and the link's lifetime filled in
     */
    public function message(Result $result): string
    {
        return $this->texts->get('state.' . $result->state, $result->language, [
            'email' => $result->email ?? '',
            'hours' => (int)($this->config->manageExpirySeconds() / 3600),
        ]);
    }

    /**
     * What keeps the manage page from working: the general setup problems,
     * plus a provider that cannot read and change subscribers
     *
     * @return array<int, string>
     */
    public function manageProblems(): array
    {
        $problems = $this->problems();

        try {
            $provider = $this->provider();
        } catch (ProviderException) {
            return $problems;
        }

        if ($provider instanceof ManagesSubscribers === false) {
            $problems[] = 'The manage page is not available for this provider: it cannot read and change a subscriber\'s lists. Supported: infomaniak, log, or your own provider implementing ManagesSubscribers.';
        }

        return $problems;
    }

    /**
     * Sends the link to the manage page. Answers `manage-sent` for every valid
     * address, known or not, and sends at most one mail per `resendMinutes`.
     *
     * @param array $input email, doi_lang, doi_return, doi_anchor, honeypot
     */
    public function requestManageLink(array $input, array $options = []): Result
    {
        $language  = $this->texts->language($options['language'] ?? $input['doi_lang'] ?? null);
        $returnUrl = $this->safeReturnUrl($options['returnUrl'] ?? $input['doi_return'] ?? null);
        $anchor    = $this->safeAnchor($options['anchor'] ?? $input['doi_anchor'] ?? null);
        $email     = trim((string)(is_scalar($input['email'] ?? null) ? $input['email'] : ''));

        $this->manageStore->cleanup($this->config->manageExpirySeconds());

        if ($email === '' || mb_strlen($email) > 254 || V::email($email) === false) {
            return new Result('invalid', ['email' => $this->errorMessage('email', $language)], $returnUrl, $language, $anchor);
        }

        $sent = new Result('manage-sent', returnUrl: $returnUrl, language: $language, anchor: $anchor, email: $email);

        if ($this->spam->honeypotFilled($input) === true) {
            return $sent;
        }

        if ($this->manageProblems() !== [] || $returnUrl === null) {
            error_log('[double-opt-in] Manage link: ' . ($returnUrl === null ? 'no page to return to (doi_return)' : implode(' | ', $this->manageProblems())));
            return new Result('failed', returnUrl: $returnUrl, language: $language, anchor: $anchor);
        }

        // At most one mail per address within resendMinutes
        $latest = $this->manageStore->findByEmail($email);

        if ($latest !== null && $latest[1]->createdAt + (int)$this->config->get('resendMinutes', 10) * 60 > time()) {
            return $sent;
        }

        $request = new Signup($email, [], [], $language, $returnUrl, time(), $anchor);
        $token   = $this->manageStore->create($request);
        $link    = $this->withQuery($this->absoluteUrl($returnUrl), ['doi_manage' => $token], $anchor);

        if ((new Mailer($this->config, $this->texts, $this->lists))->sendManageLink($request, $link) === false) {
            $this->manageStore->delete($token);
            return new Result('failed', returnUrl: $returnUrl, language: $language, anchor: $anchor);
        }

        return $sent;
    }

    /**
     * The request behind a manage token while it is valid; usable many times
     */
    public function manageRequest(string $token): Signup|null
    {
        $request = $this->manageStore->find($token);

        if ($request === null || $request->createdAt + $this->config->manageExpirySeconds() < time()) {
            return null;
        }

        return $request;
    }

    /**
     * Keys of the given lists the address currently receives: in the list's
     * group and active. Unknown addresses receive none.
     *
     * @param array<int, string> $keys
     * @return array<int, string>
     * @throws ProviderException
     */
    public function receivedLists(string $email, array $keys): array
    {
        $provider = $this->provider();
        $found    = $provider instanceof ManagesSubscribers ? $provider->find($email) : null;

        if ($found === null || ($found['status'] ?? null) !== 'active') {
            return [];
        }

        $groups = array_map('strval', $found['groups']);

        return array_values(array_filter($keys, fn ($key) => in_array((string)($this->lists->groups([$key])[0] ?? ''), $groups, true)));
    }

    /**
     * Saves the choice from the manage page: the offered lists become the ticked
     * ones, all other groups stay. Nothing ticked or `doi_action=unsubscribe`
     * unsubscribes from everything.
     *
     * @param array $input doi_manage, lists, doi_offered, doi_action, doi_lang, doi_return, doi_anchor
     */
    public function saveManage(array $input): Result
    {
        $returnUrl = $this->safeReturnUrl($input['doi_return'] ?? null);
        $anchor    = $this->safeAnchor($input['doi_anchor'] ?? null);
        $token     = (string)(is_scalar($input['doi_manage'] ?? null) ? $input['doi_manage'] : '');
        $request   = $this->manageRequest($token);
        $language  = $this->texts->language($request?->language ?? $input['doi_lang'] ?? null);

        if ($request === null) {
            return new Result('manage-expired', returnUrl: $returnUrl, language: $language, anchor: $anchor);
        }

        if ($this->manageProblems() !== []) {
            error_log('[double-opt-in] Configuration: ' . implode(' | ', $this->manageProblems()));
            return new Result('failed', returnUrl: $returnUrl, language: $language, anchor: $anchor);
        }

        $offered = $this->lists->filter((array)($input['doi_offered'] ?? []));
        $chosen  = array_values(array_intersect($this->lists->filter((array)($input['lists'] ?? [])), $offered));
        $action  = ($input['doi_action'] ?? 'save') === 'unsubscribe' || $chosen === [] ? 'unsubscribe' : 'save';

        /** @var ManagesSubscribers $provider checked in manageProblems() */
        $provider = $this->provider();

        try {
            if ($action === 'unsubscribe') {
                $provider->unsubscribe($request->email);
                $state = 'unsubscribed';
            } else {
                // The click in the mail is fresh consent, like a confirmation
                $signup = new Signup($request->email, $chosen, [], $language);
                $provider->manage($this->subscriber($signup, time(), $this->proofIp()), $this->lists->groups($offered));
                $state = 'saved';
            }
        } catch (ProviderException $e) {
            error_log('[double-opt-in] Provider failed: ' . $e->getMessage());
            return new Result('failed', returnUrl: $returnUrl, language: $language, anchor: $anchor);
        }

        $this->config->kirby()->trigger('double-opt-in.manage:after', ['email' => $request->email, 'lists' => $action === 'save' ? $chosen : [], 'action' => $action]);

        return new Result($state, returnUrl: $returnUrl, language: $language, anchor: $anchor);
    }

    /**
     * The message for an invalid field, also used by the form
     * to show errors after the redirect without JavaScript
     */
    public function errorMessage(string $field, string|null $language = null): string
    {
        return match ($field) {
            'email' => $this->texts->get('error.email', $language),
            'lists' => $this->texts->get('error.lists', $language),
            'captcha' => $this->texts->get($this->captcha->mode() === 'altcha' ? 'error.captcha.altcha' : 'error.captcha.image', $language),
            default => $this->texts->get('error.required', $language, ['field' => $this->fields->label($field, $language)]),
        };
    }

    /**
     * Hands a pending signup to the provider and deletes it.
     * On provider errors the entry stays, so the link can be tried again.
     */
    public function confirm(string $token): Result
    {
        $signup = $this->store->find($token);

        if ($signup === null) {
            // A second click on a link that already worked
            if (($done = $this->store->confirmed($token, $this->config->expirySeconds())) !== null) {
                return new Result('already', returnUrl: $done['returnUrl'] ?? null, language: $done['language'] ?? null, anchor: $done['anchor'] ?? null);
            }

            return new Result('expired');
        }

        if ($signup->createdAt + $this->config->expirySeconds() < time()) {
            $this->store->delete($token);
            return new Result('expired', returnUrl: $signup->returnUrl, language: $signup->language, anchor: $signup->anchor);
        }

        if ($this->problems() !== []) {
            error_log('[double-opt-in] Configuration: ' . implode(' | ', $this->problems()));
            return new Result('failed', returnUrl: $signup->returnUrl, language: $signup->language, anchor: $signup->anchor);
        }

        $subscriber = $this->subscriber($signup, time(), $this->proofIp());

        try {
            $this->provider()->subscribe($subscriber);
        } catch (ProviderException $e) {
            error_log('[double-opt-in] Provider failed: ' . $e->getMessage());
            return new Result('failed', returnUrl: $signup->returnUrl, language: $signup->language, anchor: $signup->anchor);
        }

        $this->store->delete($token);
        $this->store->markConfirmed($token, [
            'returnUrl' => $signup->returnUrl,
            'language'  => $signup->language,
            'anchor'    => $signup->anchor,
        ]);

        $this->config->kirby()->trigger('double-opt-in.confirm:after', ['subscriber' => $subscriber, 'signup' => $signup]);

        return new Result('confirmed', returnUrl: $signup->returnUrl, language: $signup->language, anchor: $signup->anchor);
    }

    /**
     * What a confirmation link would lead to, without confirming:
     * `pending`, `already` or `expired`. Safe for link scanners.
     */
    public function check(string $token): string
    {
        if ($this->pending($token) !== null) {
            return 'pending';
        }

        return $this->store->confirmed($token, $this->config->expirySeconds()) !== null ? 'already' : 'expired';
    }

    /**
     * The pending signup behind a token, if it is still valid
     */
    public function pending(string $token): Signup|null
    {
        $signup = $this->store->find($token);

        if ($signup === null || $signup->createdAt + $this->config->expirySeconds() < time()) {
            return null;
        }

        return $signup;
    }

    /**
     * Deletes expired pending signups
     */
    public function cleanup(): int
    {
        return $this->store->cleanup($this->config->expirySeconds());
    }

    public function provider(): Provider
    {
        return $this->provider ??= (new ProviderFactory($this->config, $this->http))->make();
    }

    /**
     * The link for the mail: back to the page with the form, where the
     * snippet confirms in the background; the plugin page without one
     */
    public function link(string $token, Signup|null $signup = null): string
    {
        if ($signup?->returnUrl === null) {
            return $this->url('confirm/' . $token);
        }

        return $this->withQuery($this->absoluteUrl($signup->returnUrl), ['doi_confirm' => $token], $signup->anchor);
    }

    /**
     * Adds query parameters and an optional fragment to a URL
     */
    public function withQuery(string $url, array $query, string|null $anchor = null): string
    {
        $url = strtok($url, '#');

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query) . ($anchor !== null ? '#' . $anchor : '');
    }

    public function absoluteUrl(string $url): string
    {
        if (str_starts_with($url, '/') === false) {
            return $url;
        }

        $site = parse_url($this->config->kirby()->url());

        return ($site['scheme'] ?? 'https') . '://' . ($site['host'] ?? 'localhost') . (isset($site['port']) ? ':' . $site['port'] : '') . $url;
    }

    /**
     * An element ID for the way back, or null
     */
    public function safeAnchor(mixed $anchor): string|null
    {
        return is_string($anchor) && preg_match('/^[A-Za-z][\w-]{0,63}$/', $anchor) === 1 ? $anchor : null;
    }

    public function url(string $path = ''): string
    {
        return rtrim($this->config->kirby()->url(), '/') . '/' . $this->config->routePrefix() . ($path !== '' ? '/' . $path : '');
    }

    /**
     * Accepts paths and URLs on this site only, so the redirect
     * after a signup cannot be abused to send visitors elsewhere
     */
    public function safeReturnUrl(mixed $url): string|null
    {
        if (is_string($url) === false || ($url = trim($url)) === '') {
            return null;
        }

        $site = parse_url($this->config->kirby()->url());
        $part = parse_url($url);

        if ($part === false || preg_match('/[\x00-\x1F\\\\]/', $url) === 1) {
            return null;
        }

        // Relative path on this site
        if (isset($part['scheme']) === false && isset($part['host']) === false) {
            return str_starts_with($url, '/') && str_starts_with($url, '//') === false ? $url : null;
        }

        if (in_array($part['scheme'] ?? '', ['http', 'https'], true) === false) {
            return null;
        }

        return ($part['host'] ?? null) === ($site['host'] ?? null) ? $url : null;
    }
}
