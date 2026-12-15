<?php

declare(strict_types=1);

use Cc2562\Cap\CapMiddleware;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Schema;
use Flarum\Extend;
use Flarum\Settings\SettingsRepositoryInterface;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__ . '/js/dist/forum.js')
        ->css(__DIR__ . '/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__ . '/js/dist/admin.js'),

    new Extend\Locales(__DIR__ . '/locale'),

    (new Extend\Middleware('forum'))
        ->add(CapMiddleware::class),

    (new Extend\Middleware('api'))
        ->add(CapMiddleware::class),

    (new Extend\Settings())
        ->default('cc2562-cap.api_endpoint', '')
        ->default('cc2562-cap.secret_key', '')
        ->default('cc2562-cap.widget_script_url', 'https://cdn.jsdelivr.net/npm/cap-widget')
        ->default('cc2562-cap.floating_script_url', 'https://cdn.jsdelivr.net/npm/cap-widget/cap-floating.min.js')
        ->default('cc2562-cap.enable_login', false)
        ->default('cc2562-cap.enable_register', false)
        ->default('cc2562-cap.enable_post', false)
        ->default('cc2562-cap.enable_search', false)
        ->default('cc2562-cap.bypass_admin', false)
        ->default('cc2562-cap.enable_account_protection', false)
        ->default('cc2562-cap.hash_account_identifier', true)
        ->default('cc2562-cap.challenge_action', 'allow')
        ->serializeToForum('capApiEndpoint', 'cc2562-cap.api_endpoint', 'strval')
        ->serializeToForum('capWidgetScriptUrl', 'cc2562-cap.widget_script_url', 'strval')
        ->serializeToForum('capFloatingScriptUrl', 'cc2562-cap.floating_script_url', 'strval')
        ->serializeToForum('capEnableLogin', 'cc2562-cap.enable_login', 'boolval')
        ->serializeToForum('capEnableRegister', 'cc2562-cap.enable_register', 'boolval')
        ->serializeToForum('capEnablePost', 'cc2562-cap.enable_post', 'boolval')
        ->serializeToForum('capEnableSearch', 'cc2562-cap.enable_search', 'boolval')
        ->serializeToForum('capBypassAdmin', 'cc2562-cap.bypass_admin', 'boolval'),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(fn () => [
            Schema\Boolean::make('capConfigured')
                ->get(function (): bool {
                    $settings = resolve(SettingsRepositoryInterface::class);
                    $endpoint = trim((string) $settings->get('cc2562-cap.api_endpoint', ''));
                    $secret = trim((string) $settings->get('cc2562-cap.secret_key', ''));
                    return $endpoint !== '' && $secret !== '';
                }),
        ]),
];
