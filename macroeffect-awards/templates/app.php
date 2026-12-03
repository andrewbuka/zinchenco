<?php
namespace Macroeffect2026;
if ( ! defined( 'ABSPATH' ) ) { exit; }
?><!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="dark">
  <title>МАКРОЭФФЕКТ — 2026</title>
  <link rel="stylesheet" href="<?php echo esc_url( MAE2026_URL . 'assets/app.css?v=' . MAE2026_VERSION ); ?>">
  <script>window.MAE2026_CONFIG=<?php echo wp_json_encode( array( 'api' => esc_url_raw( rest_url( 'macroeffect/v1' ) ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;</script>
  <script src="<?php echo esc_url( MAE2026_URL . 'assets/app.js?v=' . MAE2026_VERSION ); ?>" defer></script>
</head>
<body class="mae-body">
<div class="mae-app" id="mae-app">
  <div class="mae-stars" aria-hidden="true"></div>
  <div class="mae-branch mae-branch-left" aria-hidden="true"></div>
  <div class="mae-branch mae-branch-right" aria-hidden="true"></div>
  <div class="mae-ornament mae-ornament-left" aria-hidden="true"></div>
  <div class="mae-ornament mae-ornament-right" aria-hidden="true"></div>
  <main class="mae-main">
    <header class="mae-masthead">
      <div class="mae-emblem" aria-hidden="true">
        <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg"><ellipse cx="50" cy="50" rx="39" ry="17" stroke="currentColor" stroke-width="2"/><ellipse cx="50" cy="50" rx="39" ry="17" stroke="currentColor" stroke-width="2" transform="rotate(60 50 50)"/><ellipse cx="50" cy="50" rx="39" ry="17" stroke="currentColor" stroke-width="2" transform="rotate(120 50 50)"/><circle cx="50" cy="50" r="9" fill="currentColor"/><circle cx="10" cy="50" r="4" fill="currentColor"/><circle cx="89" cy="50" r="4" fill="currentColor"/></svg>
      </div>
      <p class="mae-eyebrow">Премия признания коллег</p>
      <p class="mae-title">МАКРОЭФФЕКТ</p>
      <p class="mae-year">2026</p>
      <div class="mae-rule" aria-hidden="true"><span></span></div>
      <p class="mae-motto">Большие люди в мире микроорганизмов.</p>
      <p class="mae-institute">Институт микробиологии Национальной академии наук Беларуси</p>
    </header>
    <div id="mae-screen" class="mae-screen" aria-live="polite">
      <div class="mae-panel mae-loading">Подготовка голосования…</div>
    </div>
    <footer class="mae-footer"><span><strong id="mae-deadline-short">25.12</strong> Завершение голосования</span><span><strong>28.12</strong> Церемония награждения</span></footer>
  </main>
</div>
</body>
</html>
