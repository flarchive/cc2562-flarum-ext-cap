# Cap CAPTCHA for Flarum 2.0 (`cc2562/flarum-ext-cap`)

**English** | [简体中文](README.zh-Hans.md)

[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Flarum 2.0](https://img.shields.io/badge/Flarum-%5E2.0.0-orange.svg)](https://flarum.org/)

A self-hostable, privacy-friendly CAPTCHA extension for **Flarum 2.0** powered by [Cap (trycap.dev)](https://trycap.dev/) — an open-source, proof-of-work alternative to Cloudflare Turnstile and reCAPTCHA — with built-in support for **capd Account Protection** and **6-digit email OTP step-up verification**.

## Features

- **Login & Registration (Normal Mode)**: Embeds `<cap-widget>` directly inside the login and sign-up modals.
- **Posting, Replying & Editing (Floating Mode)**: Automatically opens a lightweight floating Cap verification popover near the submit button when starting a discussion, replying, or editing a post.
- **Searching (Floating Mode)**: Protects discussion and post search endpoints against scraping and abuse.
- **capd Account Protection**:
  - Sends account event context (`login` / `signup`) to `/siteverify` with optional **SHA-256 identifier hashing** (recommended for privacy).
  - Reports authentication outcomes (`succeeded` / `failed`) to `/<site-key>/report`.
  - Configurable `challenge` / `step_up` verdict handling:
    - **Allow (observe mode)**
    - **Send 6-digit email OTP** (inline input right inside the login modal; uses `capd`'s `stepup.code` when provided, or generates a secure 6-digit code via Flarum's configured mailer)
    - **Block directly**
- **Granular Admin Controls**:
  - Toggle each of the 4 scenes independently (Login, Register, Post/Edit, Search).
  - Optional admin bypass for posting, editing, and searching.
  - Custom API Endpoint, Secret Key, Widget Script URL, and Floating Script URL (supports jsDelivr or self-hosted Cap / `capd` instances).
  - Safe by default: verification is automatically skipped until both API Endpoint and Secret Key are configured.

## Requirements

- Flarum `^2.0.0`
- PHP `>=8.2`
- A running [Cap](https://trycap.dev/guide/) or `capd` instance

## Installation

Install via Composer in your Flarum root directory:

```bash
composer require cc2562/flarum-ext-cap:"*"
php flarum cache:clear
```

## Updating

```bash
composer update cc2562/flarum-ext-cap
php flarum cache:clear
```

## Configuration

1. Go to **Admin → Extensions** and enable **Cap CAPTCHA**.
2. Fill in your **Cap API Endpoint (with Site Key)**, e.g. `https://cap.example.com/your-site-key/`.
3. Fill in your **Cap Secret Key** (kept server-side only).
4. Toggle the verification scenes you want to protect (Login, Register, Post/Edit, Search).
5. *(Optional)* If your server runs `capd` with Accounts enabled, turn on **Enable capd Account Protection** and choose your preferred action when `capd` returns a `challenge` verdict.

## Building Frontend Assets (For Contributors)

Pre-built assets are committed under `js/dist/`. If you modify TypeScript sources under `js/`:

```bash
cd js
npm install
npm run build
```

## License

Released under the [MIT License](LICENSE).
