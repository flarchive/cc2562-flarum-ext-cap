# Cap 验证码 for Flarum 2.0 (`cc2562/flarum-ext-cap`)

[English](README.md) | **简体中文**

[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Flarum 2.0](https://img.shields.io/badge/Flarum-%5E2.0.0-orange.svg)](https://flarum.org/)

基于开源、隐私友好的工作量证明验证码 [Cap (trycap.dev)](https://trycap.dev/zh/guide/) 开发的 **Flarum 2.0** 验证码扩展，用于替代 Cloudflare Turnstile / reCAPTCHA，并原生支持 **capd 账号风控保护（Account Protection）** 与 **6 位邮箱验证码二次确认（Challenge / Step-up）**。

## 功能特性

- **登录与注册验证（普通模式）**：在登录弹窗与注册弹窗内直接嵌入 `<cap-widget>`。
- **发帖 / 回复 / 编辑验证（浮动模式）**：发布讨论、回复或编辑帖子正文时，在按钮附近弹出轻量浮动验证框，通过后自动继续提交。
- **搜索验证（浮动模式）**：在搜索讨论或帖子时自动触发浮动验证，防止高频恶意爬虫搜索。
- **capd 账号风控保护（Account Protection）**：
  - 登录/注册校验 `/siteverify` 时自动附带账号事件上下文，并支持 **SHA-256 脱敏哈希**（推荐开启，不向 Cap 传输明文邮箱/用户名）。
  - 认证后自动向 `/<site-key>/report` 上报成功或失败结果（`succeeded` / `failed`）。
  - 支持对 `challenge` / `step_up` 裁决配置 3 种策略：
    - **仅记录放行（观察模式）**
    - **发送 6 位邮箱验证码二次确认**（直接在登录弹窗内展开 6 位验证码输入框，复用 Flarum 已配置的 SMTP 发信）
    - **直接拦截**
- **后台精细配置**：
  - 4 个验证场景均可独立开关，支持「管理员免验证（发帖 / 编辑 / 搜索）」。
  - 可自定义 Cap API 地址（含 Site Key）、Secret Key、Widget 脚本地址与浮动脚本地址（支持 jsDelivr 或自建实例）。
  - 未配置 API 地址或 Secret Key 时自动跳过验证，防止误锁后台。

## 环境要求

- Flarum `^2.0.0`
- PHP `>=8.2`
- 已部署的 [Cap](https://trycap.dev/zh/guide/) 或 `capd` 服务端实例

## 安装方式

在 Flarum 根目录执行：

```bash
composer require cc2562/flarum-ext-cap:"*"
php flarum cache:clear
```

## 更新方式

```bash
composer update cc2562/flarum-ext-cap
php flarum cache:clear
```

## 配置说明

1. 前往 Flarum 后台 **扩展** 页面，启用 **Cap CAPTCHA**。
2. 填写你的 **Cap API 地址（含 Site Key）**，例如 `https://cap.example.com/你的SiteKey/`。
3. 填写你的 **Cap Secret Key**（仅保存在服务端，绝不暴露给浏览器）。
4. 按需勾选要开启的验证场景（登录、注册、发帖/编辑、搜索）。
5. *（可选）* 如果你的 `capd` 服务端开启了 Accounts 模块，可启用 **capd 账号风控保护** 并配置 `challenge` 裁决处理策略。

## 开源协议

基于 [MIT License](LICENSE) 开源。
