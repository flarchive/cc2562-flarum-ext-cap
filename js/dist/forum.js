(() => {
    const m = globalThis.m;
    const registry = globalThis.flarum.reg;
    const get = (name) => {
        try {
            const mod = registry.get('core', name);
            return mod?.default ?? mod;
        }
        catch {
            return null;
        }
    };
    const app = get('forum/app');
    const { extend: extFn, override } = get('common/extend');
    const Button = get('common/components/Button');
    const Modal = get('common/components/Modal');
    const t = (key) => String(app.translator.trans('cc2562-cap.forum.' + key));
    const attrBool = (name) => Boolean(app.forum?.attribute?.(name));
    const attrStr = (name, fallback = '') => {
        const v = String(app.forum?.attribute?.(name) ?? '').trim();
        return v || fallback;
    };
    const apiEndpoint = () => {
        const raw = attrStr('capApiEndpoint');
        if (!raw)
            return '';
        return raw.endsWith('/') ? raw : raw + '/';
    };
    const isConfigured = () => attrBool('capConfigured') && apiEndpoint() !== '';
    const isAdminBypass = () => {
        if (!attrBool('capBypassAdmin'))
            return false;
        const u = app.session?.user;
        if (!u || typeof u.groups !== 'function')
            return false;
        const groups = u.groups() || [];
        return groups.some((g) => g && typeof g.id === 'function' && String(g.id()) === '1');
    };
    const loadedScripts = {};
    const loadScript = (src) => {
        if (!src)
            return Promise.resolve();
        const existing = loadedScripts[src];
        if (existing)
            return existing;
        loadedScripts[src] = new Promise((resolve, reject) => {
            if (document.querySelector(`script[src="${src}"]`)) {
                resolve();
                return;
            }
            const el = document.createElement('script');
            el.src = src;
            el.async = true;
            el.onload = () => resolve();
            el.onerror = () => reject(new Error('Failed to load Cap script: ' + src));
            document.head.appendChild(el);
        });
        return loadedScripts[src];
    };
    const ensureScripts = async (floating) => {
        const widgetUrl = attrStr('capWidgetScriptUrl', 'https://cdn.jsdelivr.net/npm/cap-widget');
        await loadScript(widgetUrl);
        if (floating) {
            const floatingUrl = attrStr('capFloatingScriptUrl', 'https://cdn.jsdelivr.net/npm/cap-widget/cap-floating.min.js');
            if (floatingUrl) {
                await loadScript(floatingUrl).catch(() => { });
            }
        }
    };
    // 普通模式弹窗暂存 token（用于 login / register 提交时写入 X-Cap-Token 请求头）
    let pendingNormalToken = null;
    let pendingLoginOtp = null;
    // 浮动模式交互求解器（用于发帖/编辑/搜索）
    let activeFloatingPromise = null;
    const solveFloating = (anchorSelector, labelKey) => {
        if (activeFloatingPromise)
            return activeFloatingPromise;
        activeFloatingPromise = (async () => {
            await ensureScripts(true);
            const endpoint = apiEndpoint();
            if (!endpoint)
                throw new Error('Cap endpoint not configured');
            return await new Promise((resolve, reject) => {
                const backdrop = document.createElement('div');
                backdrop.className = 'RiceCapFloating-backdrop';
                const panel = document.createElement('div');
                panel.className = 'RiceCapFloating-panel';
                const header = document.createElement('div');
                header.className = 'RiceCapFloating-header';
                const title = document.createElement('span');
                title.className = 'RiceCapFloating-title';
                title.textContent = t(labelKey);
                const closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'RiceCapFloating-close';
                closeBtn.setAttribute('aria-label', t('cancel'));
                closeBtn.textContent = '×';
                header.appendChild(title);
                header.appendChild(closeBtn);
                const widget = document.createElement('cap-widget');
                const widgetId = 'rice-cap-floating-' + Date.now();
                widget.id = widgetId;
                widget.setAttribute('data-cap-api-endpoint', endpoint);
                widget.setAttribute('data-cap-i18n-initial-state', t('widget_initial'));
                widget.setAttribute('data-cap-i18n-verifying-label', t('widget_verifying'));
                widget.setAttribute('data-cap-i18n-solved-label', t('widget_solved'));
                widget.setAttribute('data-cap-i18n-error-label', t('widget_error'));
                panel.appendChild(header);
                panel.appendChild(widget);
                document.body.appendChild(backdrop);
                document.body.appendChild(panel);
                // 定位到目标按钮或搜索框附近，空间不足时自动居中
                const anchor = document.querySelector(anchorSelector);
                if (anchor) {
                    const rect = anchor.getBoundingClientRect();
                    const panelW = Math.min(320, window.innerWidth - 24);
                    const left = Math.max(12, Math.min(window.innerWidth - panelW - 12, rect.left));
                    const preferTop = rect.top > 180 && rect.bottom + 140 > window.innerHeight;
                    const top = preferTop ? Math.max(12, rect.top - 132) : Math.min(window.innerHeight - 150, rect.bottom + 10);
                    panel.style.left = left + 'px';
                    panel.style.top = top + 'px';
                    panel.classList.add('RiceCapFloating-panel--anchored');
                }
                let settled = false;
                const cleanup = () => {
                    document.removeEventListener('keydown', onKeyDown, true);
                    backdrop.remove();
                    panel.remove();
                };
                const cancel = () => {
                    if (settled)
                        return;
                    settled = true;
                    cleanup();
                    reject(new Error('cap_cancelled'));
                };
                const onKeyDown = (ev) => {
                    if (ev.key === 'Escape')
                        cancel();
                };
                backdrop.addEventListener('click', cancel);
                closeBtn.addEventListener('click', cancel);
                document.addEventListener('keydown', onKeyDown, true);
                widget.addEventListener('solve', (ev) => {
                    const token = String(ev?.detail?.token ?? '').trim();
                    if (!token || settled)
                        return;
                    settled = true;
                    setTimeout(() => {
                        cleanup();
                        resolve(token);
                    }, 180);
                });
                widget.addEventListener('error', () => {
                    app.alerts.show({ type: 'error' }, t('verify_failed'));
                });
                // 尝试自动触发浮动求解（支持手动点击回退）
                setTimeout(() => {
                    if (settled)
                        return;
                    try {
                        if (typeof widget.solve === 'function') {
                            widget.solve();
                        }
                    }
                    catch {
                        // 等待用户点击组件完成验证
                    }
                }, 120);
            });
        })().finally(() => {
            activeFloatingPromise = null;
        });
        return activeFloatingPromise;
    };
    const detectRequestScene = (options) => {
        const method = String(options?.method || 'GET').toUpperCase();
        const rawUrl = String(options?.url || '');
        let pathname = rawUrl;
        let searchParams = null;
        try {
            const parsed = new URL(rawUrl, window.location.origin);
            pathname = parsed.pathname;
            searchParams = parsed.searchParams;
        }
        catch {
            // keep rawUrl
        }
        const clean = pathname.replace(/^\/+|\/+$/g, '').replace(/^api\//i, '').toLowerCase();
        if (method === 'POST' && (clean === 'login' || clean === 'token'))
            return 'login';
        if (method === 'POST' && (clean === 'register' || (clean === 'users' && !app.session?.user)))
            return 'register';
        if (method === 'POST' && (clean === 'discussions' || clean === 'posts'))
            return 'post';
        if (method === 'PATCH' && /^posts\/\d+$/.test(clean)) {
            const attrs = options?.body?.data?.attributes;
            if (attrs && Object.prototype.hasOwnProperty.call(attrs, 'content'))
                return 'post';
        }
        if (method === 'GET' && (clean === 'discussions' || clean === 'posts')) {
            const paramQ = options?.params?.['filter[q]'] ??
                options?.params?.filter?.q ??
                searchParams?.get('filter[q]') ??
                '';
            if (String(paramQ).trim() !== '')
                return 'search';
        }
        return null;
    };
    const attachModalCap = (modalPath, scene, settingAttr) => {
        extFn(modalPath, 'fields', function (items) {
            if (!isConfigured() || !attrBool(settingAttr))
                return;
            // 登录触发邮箱 6 位验证码二次确认时，直接在登录弹窗内展示验证码输入框
            if (scene === 'login' && this._riceCapChallengeId) {
                items.add('riceCapOtp', m('div.Form-group.RiceCapOtp-inline', [
                    m('label.RiceCapOtp-label', t('otp_title')),
                    m('p.RiceCapOtp-desc', t('otp_desc')),
                    m('input.FormControl.RiceCapOtp-input', {
                        name: 'riceCapOtp',
                        type: 'text',
                        inputmode: 'numeric',
                        autocomplete: 'one-time-code',
                        maxlength: 6,
                        placeholder: '000000',
                        value: this._riceCapOtp || '',
                        disabled: this.loading,
                        oncreate: (vnode) => {
                            setTimeout(() => vnode.dom?.focus?.(), 60);
                        },
                        oninput: (ev) => {
                            this._riceCapOtp = String(ev.target.value || '').replace(/\D+/g, '').slice(0, 6);
                        },
                    }),
                ]), -5);
                return;
            }
            const endpoint = apiEndpoint();
            items.add('riceCap', m('div.Form-group.RiceCap-field', [
                m('cap-widget', {
                    'data-cap-api-endpoint': endpoint,
                    'data-cap-i18n-initial-state': t('widget_initial'),
                    'data-cap-i18n-verifying-label': t('widget_verifying'),
                    'data-cap-i18n-solved-label': t('widget_solved'),
                    'data-cap-i18n-error-label': t('widget_error'),
                    oncreate: (vnode) => {
                        const el = vnode.dom;
                        this._riceCapEl = el;
                        this._riceCapToken = '';
                        ensureScripts(false).catch(() => { });
                        el.addEventListener('solve', (ev) => {
                            this._riceCapToken = String(ev?.detail?.token ?? '').trim();
                        });
                        el.addEventListener('reset', () => {
                            this._riceCapToken = '';
                        });
                        el.addEventListener('error', () => {
                            this._riceCapToken = '';
                        });
                    },
                }),
            ]), -10);
        });
        override(modalPath, 'onsubmit', function (original, e) {
            if (isConfigured() && attrBool(settingAttr)) {
                if (scene === 'login' && this._riceCapChallengeId) {
                    const cleanOtp = String(this._riceCapOtp || '').replace(/\D+/g, '').slice(0, 6);
                    if (cleanOtp.length !== 6) {
                        e.preventDefault();
                        app.alerts.show({ type: 'error' }, t('otp_incomplete'));
                        return;
                    }
                    pendingLoginOtp = { challengeId: this._riceCapChallengeId, otp: cleanOtp };
                    return original(e);
                }
                const w = this._riceCapEl || document.querySelector('.Modal cap-widget');
                const hidden = document.querySelector('.Modal input[name="cap-token"]');
                const token = String(this._riceCapToken || w?.token || hidden?.value || '').trim();
                if (!token) {
                    e.preventDefault();
                    app.alerts.show({ type: 'error' }, t('please_verify'));
                    return;
                }
                pendingNormalToken = { scene, token };
            }
            return original(e);
        });
        override(modalPath, 'onerror', function (original, error) {
            const firstErr = error?.response?.errors?.[0];
            const challengeId = String(firstErr?.meta?.challengeId ?? error?.xhr?.getResponseHeader?.('X-Cap-Challenge-Id') ?? '').trim();
            if (scene === 'login' && firstErr?.code === 'cap_challenge_required' && challengeId) {
                this._riceCapChallengeId = challengeId;
                this._riceCapOtp = '';
                this.loading = false;
                this.alertAttrs = {
                    type: 'info',
                    content: firstErr?.detail || t('otp_sent'),
                };
                m.redraw();
                return;
            }
            if (scene === 'login' && firstErr?.code === 'cap_otp_invalid') {
                this._riceCapOtp = '';
                this.loading = false;
                this.alertAttrs = error?.alert || {
                    type: 'error',
                    content: firstErr?.detail || t('otp_invalid'),
                };
                m.redraw();
                return;
            }
            this._riceCapToken = '';
            try {
                this._riceCapEl?.reset?.();
            }
            catch {
                // ignore
            }
            try {
                return original(error);
            }
            catch {
                this.alertAttrs = error?.alert || null;
                this.loading = false;
                m.redraw();
            }
        });
    };
    app.initializers.add('cc2562-cap', () => {
        // 1 & 2. 登录与注册弹窗（普通模式，Flarum 2.0 中为懒加载 chunk，须传模块路径字符串）
        attachModalCap('flarum/forum/components/LogInModal', 'login', 'capEnableLogin');
        attachModalCap('flarum/forum/components/SignUpModal', 'register', 'capEnableRegister');
        // 3 & 4. 统一拦截 app.request：附加登录/注册 token，并对发帖编辑 & 搜索自动调起浮动模式验证
        override(app, 'request', async function (original, options) {
            if (!isConfigured()) {
                return original(options);
            }
            const scene = detectRequestScene(options);
            if (!scene) {
                return original(options);
            }
            const nextOptions = { ...options, headers: { ...(options?.headers || {}) } };
            if ((scene === 'login' && attrBool('capEnableLogin')) || (scene === 'register' && attrBool('capEnableRegister'))) {
                if (scene === 'login' && pendingLoginOtp) {
                    nextOptions.headers['X-Cap-Challenge-Id'] = pendingLoginOtp.challengeId;
                    nextOptions.headers['X-Cap-Otp'] = pendingLoginOtp.otp;
                    pendingLoginOtp = null;
                    return original(nextOptions);
                }
                let token = '';
                if (pendingNormalToken && pendingNormalToken.scene === scene) {
                    token = pendingNormalToken.token;
                    pendingNormalToken = null;
                }
                if (!token) {
                    const w = document.querySelector('.Modal cap-widget');
                    const hidden = document.querySelector('.Modal input[name="cap-token"]');
                    token = String(w?.token || hidden?.value || '').trim();
                }
                if (token) {
                    nextOptions.headers['X-Cap-Token'] = token;
                }
                return original(nextOptions);
            }
            if (scene === 'post' && attrBool('capEnablePost') && !isAdminBypass()) {
                if (!nextOptions.headers['X-Cap-Token']) {
                    try {
                        const token = await solveFloating('.Composer .item-submit button, .Composer .Button--primary', 'floating_post_title');
                        nextOptions.headers['X-Cap-Token'] = token;
                    }
                    catch (err) {
                        if (err?.message === 'cap_cancelled') {
                            return Promise.reject({ status: 0, alert: null });
                        }
                        app.alerts.show({ type: 'error' }, t('verify_failed'));
                        return Promise.reject(err);
                    }
                }
                return original(nextOptions);
            }
            if (scene === 'search' && attrBool('capEnableSearch') && !isAdminBypass()) {
                if (!nextOptions.headers['X-Cap-Token']) {
                    try {
                        const token = await solveFloating('.Search-input, .GlobalSearch', 'floating_search_title');
                        nextOptions.headers['X-Cap-Token'] = token;
                    }
                    catch (err) {
                        if (err?.message === 'cap_cancelled') {
                            return Promise.reject({ status: 0, alert: null });
                        }
                        app.alerts.show({ type: 'error' }, t('verify_failed'));
                        return Promise.reject(err);
                    }
                }
                return original(nextOptions);
            }
            return original(options);
        });
    });
    module.exports = {};
})();
