<?php
require_once __DIR__ . '/../includes/site-paths.php';
// The LED screen has a single page: the service page. Old ad and campaign links land there with their tracking parameters.
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ' . soto_path('/pantalla-led-raos.php') . ($query !== '' ? '?' . $query : ''), true, 301);
exit;
