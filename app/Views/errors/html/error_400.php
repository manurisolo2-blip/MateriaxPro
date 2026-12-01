<?php
$cssBase  = function_exists('base_url') ? rtrim(base_url(), '/') : '';
$homeUrl  = function_exists('site_url') ? site_url('/') : '/';
$loginUrl = function_exists('site_url') ? site_url('login') : '/login';
$mxTheme  = (($_COOKIE['mx_theme'] ?? '') === 'dark') ? 'dark' : 'light';
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $mxTheme ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitud inválida (400) | MateriaX</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($cssBase, ENT_QUOTES, 'UTF-8') ?>/css/tokens.css?v=3">
    <link rel="stylesheet" href="<?= htmlspecialchars($cssBase, ENT_QUOTES, 'UTF-8') ?>/css/materiax.css?v=4">
    <style>
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: var(--color-paper, #f5f9f9); color: var(--color-ink, #14222c); font-family: var(--font-body, system-ui, -apple-system, sans-serif); }
        .mx-err-main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 2rem 1rem; }
        .mx-err-card { width: 100%; max-width: 560px; background: var(--color-paper-surface, #fff); border: 1px solid var(--color-rule, #dce5e7); border-radius: var(--radius-md, 8px); box-shadow: var(--shadow-card, 0 1px 3px rgba(15, 23, 42, 0.06)); padding: 2rem; }
        .mx-err-code { display: inline-block; font-family: var(--font-mono, monospace); font-size: 0.75rem; font-weight: 700; letter-spacing: 0.04em; padding: 0.25rem 0.6rem; border-radius: 4px; background: var(--color-warning-bg, #fdf7eb); color: var(--color-warning-text, #7a4b12); border: 1px solid var(--color-warning-border, #eed6a4); margin-bottom: 1rem; }
        .mx-err-title { margin: 0 0 0.65rem; font-size: 1.55rem; line-height: 1.2; font-weight: 700; color: var(--color-ink, #14222c); }
        .mx-err-desc { margin: 0 0 1.5rem; font-size: 0.95rem; line-height: 1.55; color: var(--color-ink-2, #4a5a66); }
        .mx-err-actions { display: flex; flex-wrap: wrap; gap: 0.75rem; }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="nav-container">
            <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" class="brand-link">Materia<span class="brand-accent">X</span></a>
        </div>
    </header>
    <main class="mx-err-main">
        <section class="mx-err-card">
            <span class="mx-err-code">ERROR 400</span>
            <h1 class="mx-err-title">Solicitud inválida o incompleta</h1>
            <p class="mx-err-desc">
                <?php if (defined('ENVIRONMENT') && ENVIRONMENT !== 'production' && !empty($message)): ?>
                    <?= nl2br(htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8')) ?>
                <?php else: ?>
                    La petición enviada no pudo validarse correctamente o la sesión de seguridad expiró. Volvé a intentarlo desde la plataforma.
                <?php endif; ?>
            </p>
            <div class="mx-err-actions">
                <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">Volver al inicio</a>
                <a href="<?= htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-secondary">Iniciar sesión</a>
            </div>
        </section>
    </main>
</body>
</html>
