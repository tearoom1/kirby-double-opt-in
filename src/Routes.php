<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Cms\App;
use Kirby\Http\Response;

/**
 * Plugin routes:
 * POST {prefix}/subscribe       signup form target
 * POST {prefix}/confirm/{token} hands the signup to the provider: JSON for the
 *                               form page's script, else a redirect back to it
 * GET  {prefix}/confirm/{token} fallback link when the form page is unknown,
 *                               shows a confirm button
 * GET  {prefix}/status/{state}  result of that fallback, safe to reload
 * POST {prefix}/manage/request  sends the link to the manage page
 * POST {prefix}/manage/save     saves the choice on the manage page
 * GET  {prefix}/captcha         a new picture for the image captcha
 */
class Routes
{
    public static function all(App $kirby): array
    {
        // Kirby binds route actions to the Route object, so `static::`
        // would point there; the actions name this class explicitly
        $prefix = (new Config($kirby))->routePrefix();

        return [
            [
                'pattern' => $prefix . '/subscribe',
                'method'  => 'POST',
                'action'  => fn () => Routes::subscribe(),
            ],
            [
                'pattern' => $prefix . '/confirm/(:alphanum)',
                'method'  => 'GET|POST',
                'action'  => fn (string $token) => Routes::confirm($token),
            ],
            [
                'pattern' => $prefix . '/manage/request',
                'method'  => 'POST',
                'action'  => fn () => Routes::manageRequest(),
            ],
            [
                'pattern' => $prefix . '/manage/save',
                'method'  => 'POST',
                'action'  => fn () => Routes::manageSave(),
            ],
            [
                'pattern' => $prefix . '/captcha',
                'method'  => 'GET',
                'action'  => fn () => Routes::captcha(),
            ],
            [
                'pattern' => $prefix . '/status/(confirmed|already|expired|failed)',
                'method'  => 'GET',
                'action'  => fn (string $state) => Routes::status($state),
            ],
        ];
    }

    public static function subscribe(): Response
    {
        $kirby   = App::instance();
        $request = $kirby->request();
        $input   = $request->body()->toArray();
        $optIn   = OptIn::for($kirby);
        $result  = $optIn->request($input);

        if (static::wantsJson() === true) {
            $status = match ($result->state) {
                'invalid' => 422,
                'failed'  => 500,
                default   => 200,
            };

            return Response::json([
                ...$result->toArray(),
                'message' => $optIn->texts->get('state.' . $result->state, $result->language),
            ], $status);
        }

        // Back to the form, with the state for the snippet to show
        $target = $result->returnUrl ?? $kirby->site()->url($result->language);
        $query  = ['doi' => $result->state];

        if ($result->errors !== []) {
            $query['doi_fields'] = implode(',', array_keys($result->errors));
        }

        return Response::redirect($optIn->withQuery($optIn->absoluteUrl($target), $query, $optIn->safeAnchor($input['doi_anchor'] ?? null)), 303);
    }

    /**
     * A new picture for the image captcha; nothing when the image captcha is off
     */
    public static function captcha(): Response|false
    {
        $captcha = OptIn::for(App::instance())->captcha;

        if ($captcha->mode() !== 'image' || $captcha->problem() !== null) {
            return false;
        }

        return $captcha->image();
    }

    public static function manageRequest(): Response
    {
        $kirby  = App::instance();
        $optIn  = OptIn::for($kirby);
        $input  = $kirby->request()->body()->toArray();
        $result = $optIn->requestManageLink($input);

        if (static::wantsJson() === true) {
            return static::json($optIn, $result);
        }

        $query = ['doi' => $result->state];

        if ($result->state === 'manage-sent') {
            $query['email'] = $result->email;
        }

        if ($result->errors !== []) {
            $query['doi_fields'] = implode(',', array_keys($result->errors));
        }

        return Response::redirect($optIn->withQuery($optIn->absoluteUrl($result->returnUrl ?? $kirby->site()->url($result->language)), $query, $result->anchor), 303);
    }

    public static function manageSave(): Response
    {
        $kirby  = App::instance();
        $optIn  = OptIn::for($kirby);
        $input  = $kirby->request()->body()->toArray();
        $result = $optIn->saveManage($input);

        if (static::wantsJson() === true) {
            return static::json($optIn, $result);
        }

        // Back to the page; the token stays, so the choice is shown again
        $query = $result->state === 'manage-expired' ? [] : ['doi_manage' => (string)($input['doi_manage'] ?? '')];
        $query['doi'] = $result->state;

        return Response::redirect($optIn->withQuery($optIn->absoluteUrl($result->returnUrl ?? $kirby->site()->url($result->language)), $query, $result->anchor), 303);
    }

    protected static function json(OptIn $optIn, Result $result): Response
    {
        $status = match ($result->state) {
            'invalid'        => 422,
            'manage-expired' => 410,
            'failed'         => 500,
            default          => 200,
        };

        return Response::json([...$result->toArray(), 'message' => $optIn->message($result)], $status);
    }

    public static function confirm(string $token): Response
    {
        $kirby = App::instance();
        $optIn = OptIn::for($kirby);

        // A GET only shows the button, unless the site wants direct confirmation.
        // Mail scanners open links; they must not confirm on the visitor's behalf.
        if ($kirby->request()->method() === 'GET' && $optIn->config->get('confirmStep', 'button') !== 'direct') {
            $signup = $optIn->pending($token);

            if ($signup === null) {
                return static::finish($optIn, new Result('expired'));
            }

            return static::page($optIn, new Result('confirm', returnUrl: $signup->returnUrl, language: $signup->language), $token, $signup);
        }

        $result = $optIn->confirm($token);

        // The form page confirms in the background and shows the answer itself
        if (static::wantsJson() === true) {
            $status = match ($result->state) {
                'expired' => 410,
                'failed'  => 503,
                default   => 200,
            };

            return Response::json([
                ...$result->toArray(),
                'message' => $optIn->texts->get('state.' . $result->state, $result->language),
            ], $status);
        }

        return static::finish($optIn, $result);
    }

    public static function status(string $state): Response
    {
        $kirby   = App::instance();
        $optIn   = OptIn::for($kirby);
        $request = $kirby->request();

        return static::page($optIn, new Result(
            $state,
            returnUrl: $optIn->safeReturnUrl($request->get('return')),
            language: is_string($request->get('lang')) ? $request->get('lang') : null
        ));
    }

    /**
     * Redirects a final state to the `page` option, the form's own page
     * or the status route, so reloading never posts the confirmation again
     */
    protected static function finish(OptIn $optIn, Result $result): Response
    {
        $kirby    = $optIn->config->kirby();
        $language = $optIn->texts->language($result->language);
        $target   = $optIn->config->get('page');

        if (is_string($target) === true && ($page = $kirby->page($target)) !== null) {
            return Response::redirect($page->url($kirby->multilang() ? $language : null) . '?doi=' . $result->state, 303);
        }

        if ($result->returnUrl !== null) {
            return Response::redirect($optIn->withQuery($optIn->absoluteUrl($result->returnUrl), ['doi' => $result->state], $result->anchor), 303);
        }

        $query = ['lang' => $language];

        return Response::redirect($optIn->url('status/' . $result->state) . '?' . http_build_query($query), 303);
    }

    /**
     * Renders the standalone page
     */
    protected static function page(OptIn $optIn, Result $result, string|null $token = null, Signup|null $signup = null): Response
    {
        $kirby    = $optIn->config->kirby();
        $language = $optIn->texts->language($result->language);

        if ($kirby->multilang() === true) {
            $kirby->setCurrentLanguage($language);
            $kirby->setCurrentTranslation($language);
        }

        $html = snippet('double-opt-in/page', [
            'state'     => $result->state,
            'token'     => $token,
            'signup'    => $signup,
            'language'  => $language,
            'texts'     => $optIn->texts,
            'lists'     => $signup !== null ? array_map(fn ($key) => $optIn->lists->label($key, $language), $signup->lists) : [],
            'action'    => $token !== null ? $optIn->link($token) : null,
            'returnUrl' => $result->returnUrl ?? $kirby->site()->url($kirby->multilang() ? $language : null),
            'site'      => $kirby->site(),
        ], true);

        $status = match ($result->state) {
            'expired' => 410,
            'failed'  => 503,
            default   => 200,
        };

        return new Response($html, 'text/html', $status, [
            'Cache-Control'   => 'no-store',
            'X-Robots-Tag'    => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    protected static function wantsJson(): bool
    {
        $request = App::instance()->request();
        $accept  = (string)$request->header('Accept');

        return str_contains($accept, 'application/json') || $request->header('X-Requested-With') === 'XMLHttpRequest';
    }
}
