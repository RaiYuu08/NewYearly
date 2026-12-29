<?php
// includes/header.php — shared header + navigation.
// Include at the top of every page.
// $page = current page name (used to highlight the active nav link).
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) : 'NewYearly' ?> | NewYearly</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="index.php">NewYearly</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link <?= $page === 'events' ? 'active' : '' ?>" href="index.php?page=events">Party Events</a></li>
                <li class="nav-item"><a class="nav-link <?= $page === 'guests' ? 'active' : '' ?>" href="index.php?page=guests">Guest List</a></li>
                <li class="nav-item"><a class="nav-link <?= $page === 'food' ? 'active' : '' ?>" href="index.php?page=food">Food & Drinks</a></li>
                <li class="nav-item"><a class="nav-link <?= $page === 'schedule' ? 'active' : '' ?>" href="index.php?page=schedule">Schedule</a></li>
                <li class="nav-item"><a class="nav-link <?= $page === 'expenses' ? 'active' : '' ?>" href="index.php?page=expenses">Expenses</a></li>
            </ul>
        </div>
    </div>
</nav>

<main class="container py-4">
    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-info"><?= e($_GET['msg']) ?></div>
    <?php endif; ?>
