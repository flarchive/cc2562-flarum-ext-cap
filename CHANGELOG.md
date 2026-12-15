# Changelog

## v1.0.0 - 2026-12-15
- Initial public release as `cc2562/flarum-ext-cap` for Flarum 2.0.
- Normal-mode `<cap-widget>` verification for Login and Registration modals.
- Floating-mode Cap verification for Posting, Replying, Editing posts, and Searching.
- Full `capd` Account Protection integration (`/siteverify` account payload, optional SHA-256 identifier hashing, and `/<site-key>/report` outcome reporting).
- Inline 6-digit email OTP step-up verification in `LogInModal` when `capd` returns a `challenge` verdict.
- English (`en`) and Simplified Chinese (`zh-Hans`) translations.
