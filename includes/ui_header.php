<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'NewYearly — NYE Planner';
$activeNav = $activeNav ?? '';
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/nye-theme.css" rel="stylesheet">
</head>
<body class="nye-body">
<nav class="navbar navbar-expand-lg nye-navbar sticky-top mb-4">
  <div class="container">
    <a class="navbar-brand fw-semibold" href="index.php">
      <span class="nye-accent">&#10022;</span> NewYearly
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nyeNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="nyeNav">
      <ul class="navbar-nav ms-auto gap-1">
        <li class="nav-item"><a class="nav-link <?= $activeNav === 'events' ? 'active' : '' ?>" href="index.php">Events</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeNav === 'guests' ? 'active' : '' ?>" href="guests.php">Guests &amp; Potluck</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeNav === 'schedule' ? 'active' : '' ?>" href="schedule.php">Schedule</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeNav === 'expenses' ? 'active' : '' ?>" href="expenses.php">Expenses</a></li>
      </ul>
    </div>
  </div>
</nav>
<main class="container pb-5">
