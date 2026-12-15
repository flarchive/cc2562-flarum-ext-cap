(() => {
    const registry = globalThis.flarum.reg;
    const get = (name) => {
        const mod = registry.get('core', name);
        return mod?.default ?? mod;
    };
    const app = get('admin/app');
    const Extend = get('common/extenders');
    const t = (key) => app.translator.trans('cc2562-cap.admin.' + key);
    const extend = [
        new Extend.Admin()
            .setting(() => ({
            setting: 'cc2562-cap.api_endpoint',
            type: 'text',
            label: t('settings.api_endpoint_label'),
            help: t('settings.api_endpoint_help'),
            placeholder: 'https://cap.example.com/<site-key>/',
        }))
            .setting(() => ({
            setting: 'cc2562-cap.secret_key',
            type: 'password',
            label: t('settings.secret_key_label'),
            help: t('settings.secret_key_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.widget_script_url',
            type: 'text',
            label: t('settings.widget_script_url_label'),
            help: t('settings.widget_script_url_help'),
            placeholder: 'https://cdn.jsdelivr.net/npm/cap-widget',
        }))
            .setting(() => ({
            setting: 'cc2562-cap.floating_script_url',
            type: 'text',
            label: t('settings.floating_script_url_label'),
            help: t('settings.floating_script_url_help'),
            placeholder: 'https://cdn.jsdelivr.net/npm/cap-widget/cap-floating.min.js',
        }))
            .setting(() => ({
            setting: 'cc2562-cap.enable_login',
            type: 'bool',
            label: t('settings.enable_login_label'),
            help: t('settings.enable_login_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.enable_register',
            type: 'bool',
            label: t('settings.enable_register_label'),
            help: t('settings.enable_register_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.enable_post',
            type: 'bool',
            label: t('settings.enable_post_label'),
            help: t('settings.enable_post_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.enable_search',
            type: 'bool',
            label: t('settings.enable_search_label'),
            help: t('settings.enable_search_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.bypass_admin',
            type: 'bool',
            label: t('settings.bypass_admin_label'),
            help: t('settings.bypass_admin_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.enable_account_protection',
            type: 'bool',
            label: t('settings.enable_account_protection_label'),
            help: t('settings.enable_account_protection_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.hash_account_identifier',
            type: 'bool',
            label: t('settings.hash_account_identifier_label'),
            help: t('settings.hash_account_identifier_help'),
        }))
            .setting(() => ({
            setting: 'cc2562-cap.challenge_action',
            type: 'select',
            options: {
                allow: t('settings.challenge_action_allow'),
                email_otp: t('settings.challenge_action_email_otp'),
                block: t('settings.challenge_action_block'),
            },
            label: t('settings.challenge_action_label'),
            help: t('settings.challenge_action_help'),
        })),
    ];
    module.exports = { extend };
})();
