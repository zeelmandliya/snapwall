<?php
declare(strict_types=1);
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';
$cfg = Settings::displayConfig();
?><!doctype html>
<html lang="en" data-accent="<?= e(Settings::str('accent')) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(Settings::str('event_title')) ?> screen</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="display" data-transition="<?= e($cfg['transition']) ?>" data-fit="<?= e($cfg['fit']) ?>" data-bg="<?= e($cfg['background']) ?>" data-seconds="<?= e($cfg['slide_seconds']) ?>" data-layout="<?= e($cfg['layout']) ?>">
<div class="stage">
  <div id="backdrop" class="backdrop"></div>
  <div id="gallery" class="gallery" aria-hidden="true"></div>
  <img id="imgA" class="slide" alt="">
  <img id="imgB" class="slide" alt="">
  <div id="message" class="message" hidden></div>
  <div id="timer" class="timer" hidden><strong id="timerNum">0</strong><span>s</span></div>
  <div id="progress" class="progress" hidden><i id="progressBar"></i></div>
  <div id="empty" class="empty">
    <h1>No photos yet.</h1>
    <p>Be the first. Open <strong id="joinUrlBig"></strong> on your phone.</p>
  </div>
</div>
<script src="assets/js/display.js"></script>
</body>
</html>
